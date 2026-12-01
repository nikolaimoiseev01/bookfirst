<?php

namespace App\Filament\Pages;

use App\Models\Collection\Collection;
use App\Models\Collection\Participation;
use App\Models\OwnBook\OwnBook;
use App\Services\PriceCalculation\CalculateParticipationService;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\HtmlString;

class CostAnalysisDashboard extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.cost-analysis-dashboard';

    protected static ?string $navigationLabel = 'Себестоимость изданий';
    protected static ?string $title = 'Анализ себестоимости и маржи';
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';
    protected static ?int $navigationSort = 15;

    public ?string $startDate = null;
    public ?string $endDate = null;
    public array $analysisTableRows = [];

    public function resetFilters(): void
    {
        $this->startDate = null;
        $this->endDate = null;
    }

    public function updatedStartDate(): void
    {
        $this->resetTablePage();
    }

    public function updatedEndDate(): void
    {
        $this->resetTablePage();
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (?string $sortColumn, ?string $sortDirection, ?string $search, ?array $filters, int|string $page, int|string $recordsPerPage): LengthAwarePaginator {
                $type = data_get($filters, 'type.value') ?? data_get($filters, 'type');
                $type = in_array($type, ['book', 'collection'], true) ? $type : null;
                $rows = $this->analysisTableRows;
                if ($rows === []) {
                    $rows = $this->getViewData()['analysisTableRows'] ?? [];
                }

                $sortColumn ??= 'created_at';
                $sortDirection ??= 'desc';

                $records = collect($rows)
                    ->when(filled($type), fn (SupportCollection $items) => $items->where('type', $type))
                    ->when(filled($search), fn (SupportCollection $items) => $items->filter(fn (array $record) =>
                        str_contains(mb_strtolower($record['title']), mb_strtolower($search))
                        || str_contains(mb_strtolower($record['author'] ?? ''), mb_strtolower($search))))
                    ->when(filled($sortColumn), fn (SupportCollection $items) => $items->sortBy($sortColumn, SORT_NATURAL, $sortDirection === 'desc'))
                    ->values();
                $perPage = $recordsPerPage === 'all' ? max(1, $records->count()) : max(1, (int) $recordsPerPage);
                $currentPage = max(1, (int) $page);

                return new LengthAwarePaginator(
                    $records->forPage($currentPage, $perPage)->values(),
                    $records->count(),
                    $perPage,
                    $currentPage,
                    ['path' => request()->url(), 'pageName' => 'page'],
                );
            })
            ->columns([
                TextColumn::make('type')
                    ->label('Тип издания')
                    ->formatStateUsing(fn ($state) => $state === 'book' ? 'Собственная книга' : 'Сборник')
                    ->badge()
                    ->color(fn ($state) => $state === 'book' ? 'info' : 'primary')
                    ->toggleable(),
                TextColumn::make('title')
                    ->label('Издание')
                    ->searchable()
                    ->formatStateUsing(fn ($state, array $record) => filled($record['author'] ?? null) ? "{$record['author']}: {$state}" : $state)
                    ->sortable()
                    ->tooltip(fn (array $record): Htmlable => $this->detailsTooltip($record))
                    ->url(fn (array $record): string => $record['url'])
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Создано')
                    ->dateTime('d.m.Y')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('copies')->label('Экземпляров')->numeric(decimalPlaces: 0, thousandsSeparator: ' ')->sortable()->toggleable(),
                TextColumn::make('margin')
                    ->label('Маржа')
                    ->formatStateUsing(fn ($state) => $this->money($state))
                    ->badge()
                    ->color(fn (array $record) => ($record['margin'] ?? 0) < 0 ? 'danger' : 'success')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('margin_percent')
                    ->label('Маржа, %')
                    ->formatStateUsing(fn ($state) => $state === null ? '—' : number_format((float) $state, 1, ',', ' ') . '%')
                    ->badge()
                    ->color(fn (array $record) => ($record['margin_percent'] ?? 0) < 0 ? 'danger' : 'success')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('pages')->label('Страниц')->numeric(decimalPlaces: 0, thousandsSeparator: ' ')->sortable()->toggleable(),
                TextColumn::make('cover_type')->label('Обложка')->toggleable(),
                TextColumn::make('inside_color')->label('Цветность блока')->toggleable(),
                TextColumn::make('pages_color')->label('Цветных страниц')->numeric(decimalPlaces: 0)->toggleable(),
                TextColumn::make('revenue')->label('Цена печати')->formatStateUsing(fn ($state) => $this->money($state))->sortable()->toggleable(),
                TextColumn::make('cost')->label('Себестоимость')->formatStateUsing(fn ($state) => $this->money($state))->sortable()->toggleable(),
                TextColumn::make('price_per_page')->label('Наша цена / стр.')->formatStateUsing(fn ($state) => $state === null ? '—' : $this->money($state, 2))->sortable()->toggleable(),
                TextColumn::make('cost_per_page')->label('Себестоимость / стр.')->formatStateUsing(fn ($state) => $state === null ? '—' : $this->money($state, 2))->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Тип издания')
                    ->options(['book' => 'Собственные книги', 'collection' => 'Сборники']),
            ])
            ->defaultSort('created_at', 'desc')
            ->searchable()
            ->striped()
            ->columnManager()
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(10)
            ->emptyStateHeading('Нет изданий с заполненной себестоимостью')
            ->emptyStateDescription('Измените период или снимите фильтры, чтобы показать другие издания.');
    }

    private function detailsTooltip(array $record): Htmlable
    {
        $rows = $record['type'] === 'book'
            ? [
                ['Обложка', $record['cover_type'] ?: 'Не указана'],
                ['Страниц', $record['pages'] ?: '—'],
                ['Цветность блока', $record['inside_color'] ?: 'Не указана'],
                ['Цветных страниц', $record['pages_color'] ?? 0],
                ['Экземпляров', $record['copies'] ?? '—'],
                ['Цена печати', $this->money($record['revenue'])],
                ['Себестоимость', $this->money($record['cost'])],
                ['Наша цена / страница', $this->money($record['price_per_page'], 2)],
                ['Себестоимость / страница', $this->money($record['cost_per_page'], 2)],
            ]
            : [
                ['Страниц', $record['pages'] ?: '—'],
                ['Обложка', 'Мягкая'],
                ['Цветность блока', 'Чёрно-белый'],
                ['Цветных страниц', '0'],
                ['Себестоимость экземпляра', $this->money($record['unit_cost'])],
                ['Экземпляров', number_format((float) $record['copies'], 0, ',', ' ')],
                ['Себестоимость тиража', $this->money($record['cost'])],
                ['Расчётная выручка печати', $this->money($record['revenue'])],
                ['Наша цена / страница', $this->money($record['price_per_page'], 2)],
                ['Себестоимость / страница', $this->money($record['cost_per_page'], 2)],
            ];

        $items = collect($rows)->map(fn (array $row) => '<div style="display:flex;justify-content:space-between;gap:20px;padding:8px 0;border-bottom:1px solid rgba(148,163,184,.2)"><span style="color:#94a3b8">' . e($row[0]) . '</span><strong style="text-align:right;color:#f8fafc">' . e((string) $row[1]) . '</strong></div>')->implode('');
        $html = '<div class="cost-analysis-tooltip-card" style="width:360px;max-width:80vw;padding:16px;border:1px solid #374151;border-radius:12px;background:#111827;color:#f8fafc;box-shadow:0 12px 32px rgba(0,0,0,.28)"><div style="font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#a5b4fc;margin-bottom:8px">Параметры печати</div><div style="font-size:16px;font-weight:700;margin-bottom:8px">' . e($record['title']) . '</div>' . $items . '</div>';

        return new HtmlString($html);
    }

    private function money(mixed $value, int $decimals = 0): string
    {
        return number_format((float) $value, $decimals, ',', ' ') . ' ₽';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole('admin|super_admin|secondary_admin') ?? false;
    }

    protected function getViewData(): array
    {
        $start = $this->startDate ? \Illuminate\Support\Carbon::parse($this->startDate)->startOfDay() : null;
        $end = $this->endDate ? \Illuminate\Support\Carbon::parse($this->endDate)->endOfDay() : null;
        $books = OwnBook::query()
            ->with('initialPrintOrder')
            ->whereHas('initialPrintOrder')
            ->when($start, fn ($query) => $query->whereHas('initialPrintOrder', fn ($order) => $order->where('created_at', '>=', $start)))
            ->when($end, fn ($query) => $query->whereHas('initialPrintOrder', fn ($order) => $order->where('created_at', '<=', $end)))
            ->orderBy('title')
            ->get()
            ->map(function (OwnBook $book) {
                $order = $book->initialPrintOrder;
                $book->analysis_revenue = (float) ($order->price_print ?? 0);
                $book->analysis_cost = $order->cost_price;
                $book->analysis_margin = $order->cost_price === null ? null : $book->analysis_revenue - (float) $order->cost_price;
                $book->analysis_margin_percent = $book->analysis_revenue > 0 && $book->analysis_margin !== null
                    ? $book->analysis_margin / $book->analysis_revenue * 100 : null;
                return $book;
            });

        $collections = Collection::query()
            ->with(['participations' => fn ($query) => $query->with(['printOrder', 'promocode'])
                ->whereHas('printOrder', fn ($order) => $order
                    ->when($start, fn ($q) => $q->where('created_at', '>=', $start))
                    ->when($end, fn ($q) => $q->where('created_at', '<=', $end)))])
            ->whereHas('participations.printOrder', fn ($order) => $order
                ->when($start, fn ($q) => $q->where('created_at', '>=', $start))
                ->when($end, fn ($q) => $q->where('created_at', '<=', $end)))
            ->orderBy('title')
            ->get()
            ->map(function (Collection $collection) {
                $orders = $collection->participations
                    ->filter(fn (Participation $participation) => $participation->printOrder && (int) $participation->printOrder->books_cnt > 0);
                $collection->analysis_copies = (int) $orders->sum(fn ($participation) => $participation->printOrder->books_cnt);
                $collection->analysis_revenue = (float) $orders->sum(function (Participation $participation) use ($collection) {
                    $order = $participation->printOrder;
                    return (new CalculateParticipationService(
                        $participation->pages ?: $collection->pages,
                        true,
                        $order->books_cnt,
                        (float) $participation->price_check > 0,
                        $participation->promocode?->discount ?? 0,
                    ))->calculate()['pricePrint'];
                });
                $collection->analysis_cost = $collection->cost_price === null ? null : (float) $collection->cost_price * $collection->analysis_copies;
                $collection->analysis_margin = $collection->analysis_cost === null ? null : $collection->analysis_revenue - $collection->analysis_cost;
                $collection->analysis_margin_percent = $collection->analysis_revenue > 0 && $collection->analysis_margin !== null
                    ? $collection->analysis_margin / $collection->analysis_revenue * 100 : null;
                return $collection;
            });

        $bookCosted = $books->whereNotNull('analysis_margin');
        $collectionCosted = $collections->whereNotNull('analysis_margin');
        $bookTableRows = $books->filter(fn (OwnBook $book) => $book->analysis_cost !== null)->map(fn (OwnBook $book) => [
            '__key' => 'book-' . $book->id,
            'type' => 'book',
            'title' => $book->title,
            'author' => $book->author,
            'url' => $book->adminEditPageWithoutLogin(),
            'created_at' => $book->created_at?->toDateTimeString(),
            'copies' => $book->initialPrintOrder->books_cnt,
            'revenue' => $book->analysis_revenue,
            'cost' => $book->analysis_cost,
            'price_per_page' => $book->pages > 0 && $book->initialPrintOrder->books_cnt > 0 ? $book->analysis_revenue / $book->initialPrintOrder->books_cnt / $book->pages : null,
            'cost_per_page' => $book->pages > 0 && $book->initialPrintOrder->books_cnt > 0 ? $book->analysis_cost / $book->initialPrintOrder->books_cnt / $book->pages : null,
            'margin' => $book->analysis_margin,
            'margin_percent' => $book->analysis_margin_percent,
            'cover_type' => $book->initialPrintOrder->cover_type,
            'pages' => $book->pages,
            'inside_color' => $book->initialPrintOrder->inside_color,
            'pages_color' => $book->initialPrintOrder->pages_color,
        ]);
        $collectionTableRows = $collections->filter(fn (Collection $collection) => $collection->cost_price !== null)->map(fn (Collection $collection) => [
            '__key' => 'collection-' . $collection->id,
            'type' => 'collection',
            'title' => $collection->title,
            'author' => null,
            'url' => $collection->adminEditPageWithoutLogin(),
            'created_at' => $collection->created_at?->toDateTimeString(),
            'pages' => $collection->pages,
            'copies' => $collection->analysis_copies,
            'revenue' => $collection->analysis_revenue,
            'unit_cost' => $collection->cost_price,
            'price_per_page' => $collection->pages > 0 && $collection->analysis_copies > 0 ? $collection->analysis_revenue / $collection->analysis_copies / $collection->pages : null,
            'cost_per_page' => $collection->pages > 0 ? (float) $collection->cost_price / $collection->pages : null,
            'cover_type' => 'Мягкая',
            'inside_color' => 'Чёрно-белый',
            'pages_color' => 0,
            'cost' => $collection->analysis_cost,
            'margin' => $collection->analysis_margin,
            'margin_percent' => $collection->analysis_margin_percent,
        ]);
        $analysisTableRows = $bookTableRows->concat($collectionTableRows)->values()->all();
        $this->analysisTableRows = $analysisTableRows;

        return [
            'books' => $books,
            'collections' => $collections,
            'analysisTableRows' => $analysisTableRows,
            'summary' => [
                'books_margin' => $bookCosted->sum('analysis_margin'),
                'books_count' => $books->count(),
                'books_missing_cost' => $books->whereNull('analysis_cost')->count(),
                'collections_margin' => $collectionCosted->sum('analysis_margin'),
                'collections_count' => $collections->count(),
                'collections_missing_cost' => $collections->whereNull('analysis_cost')->count(),
                'total_margin' => $bookCosted->sum('analysis_margin') + $collectionCosted->sum('analysis_margin'),
            ],
        ];
    }
}
