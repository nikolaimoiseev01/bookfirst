<x-filament-panels::page>
    @php($money = fn ($value) => number_format((float) $value, 0, ',', ' ') . ' ₽')
    <div class="space-y-8">
        <x-filament::section heading="Период" icon="heroicon-o-calendar-days" collapsible collapsed compact>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <label class="space-y-1.5"><span class="text-sm font-medium text-gray-700 dark:text-gray-300">С даты</span><input type="date" wire:model.live="startDate" class="fi-input block w-full rounded-lg border-gray-300 bg-white shadow-sm focus:border-primary-600 focus:ring-primary-600 dark:border-white/10 dark:bg-white/5 dark:text-white"></label>
                <label class="space-y-1.5"><span class="text-sm font-medium text-gray-700 dark:text-gray-300">По дату</span><input type="date" wire:model.live="endDate" class="fi-input block w-full rounded-lg border-gray-300 bg-white shadow-sm focus:border-primary-600 focus:ring-primary-600 dark:border-white/10 dark:bg-white/5 dark:text-white"></label>
                <div class="flex items-end"><x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="resetFilters">Сбросить фильтры</x-filament::button></div>
            </div>
            <p class="mt-3 text-xs text-gray-500">Даты применяются по времени создания заказа печати. Пустой диапазон показывает все заказы.</p>
        </x-filament::section>

        <x-filament::section heading="Экономика изданий" description="Собственные книги и сборники с заполненной себестоимостью. Используйте фильтр и поиск в таблице.">
            {{ $this->table }}
        </x-filament::section>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-filament::section class="h-full"><div class="flex items-start justify-between"><div><div class="text-sm text-gray-500">Маржа всего</div><div class="mt-2 text-2xl font-bold tracking-tight text-gray-950 dark:text-white">{{ $money($summary['total_margin']) }}</div></div><div class="rounded-lg bg-primary-50 p-2 text-primary-600 dark:bg-primary-400/10 dark:text-primary-400"><x-filament::icon icon="heroicon-o-banknotes" class="h-6 w-6" /></div></div><div class="mt-3 text-xs text-gray-500">По изданиям с заполненной себестоимостью</div></x-filament::section>
            <x-filament::section class="h-full"><div class="flex items-start justify-between"><div><div class="text-sm text-gray-500">Собственные книги</div><div class="mt-2 text-2xl font-bold tracking-tight text-gray-950 dark:text-white">{{ $money($summary['books_margin']) }}</div></div><div class="rounded-lg bg-sky-50 p-2 text-sky-600 dark:bg-sky-400/10 dark:text-sky-400"><x-filament::icon icon="heroicon-o-book-open" class="h-6 w-6" /></div></div><div class="mt-3 text-xs text-gray-500">{{ $summary['books_count'] }} книг · {{ $summary['books_missing_cost'] }} без себестоимости</div></x-filament::section>
            <x-filament::section class="h-full"><div class="flex items-start justify-between"><div><div class="text-sm text-gray-500">Сборники</div><div class="mt-2 text-2xl font-bold tracking-tight text-gray-950 dark:text-white">{{ $money($summary['collections_margin']) }}</div></div><div class="rounded-lg bg-violet-50 p-2 text-violet-600 dark:bg-violet-400/10 dark:text-violet-400"><x-filament::icon icon="heroicon-o-rectangle-stack" class="h-6 w-6" /></div></div><div class="mt-3 text-xs text-gray-500">{{ $summary['collections_count'] }} сборников · {{ $summary['collections_missing_cost'] }} без себестоимости</div></x-filament::section>
            <x-filament::section class="h-full"><div class="flex items-start justify-between"><div><div class="text-sm text-gray-500">Покрытие данных</div><div class="mt-2 text-2xl font-bold tracking-tight text-gray-950 dark:text-white">{{ max(0, $summary['books_count'] + $summary['collections_count'] - $summary['books_missing_cost'] - $summary['collections_missing_cost']) }}</div></div><div class="rounded-lg bg-amber-50 p-2 text-amber-600 dark:bg-amber-400/10 dark:text-amber-400"><x-filament::icon icon="heroicon-o-clipboard-document-check" class="h-6 w-6" /></div></div><div class="mt-3 text-xs text-gray-500">из {{ $summary['books_count'] + $summary['collections_count'] }} изданий имеют себестоимость</div></x-filament::section>
        </div>

        <div class="grid gap-6 xl:grid-cols-3">
            <x-filament::section heading="Сравнение категорий" description="Распределение суммарной маржи">
                @php($bookShare = $summary['total_margin'] > 0 ? max(0, min(100, $summary['books_margin'] / $summary['total_margin'] * 100)) : 0)
                <div class="flex flex-col items-center py-4">
                    <div class="relative grid h-44 w-44 place-items-center rounded-full" style="background: conic-gradient(#0ea5e9 0% {{ $bookShare }}%, #8b5cf6 {{ $bookShare }}% 100%)"><div class="grid h-32 w-32 place-items-center rounded-full bg-white text-center dark:bg-gray-900"><div><div class="text-xs text-gray-500">Общая маржа</div><div class="mt-1 text-lg font-bold">{{ $money($summary['total_margin']) }}</div></div></div></div>
                    <div class="mt-6 grid w-full grid-cols-2 gap-3"><div class="rounded-lg bg-sky-50 p-3 dark:bg-sky-400/10"><div class="flex items-center gap-2 text-xs text-gray-500"><span class="h-2.5 w-2.5 rounded-full bg-sky-500"></span>Книги</div><div class="mt-1 font-semibold">{{ $money($summary['books_margin']) }}</div></div><div class="rounded-lg bg-violet-50 p-3 dark:bg-violet-400/10"><div class="flex items-center gap-2 text-xs text-gray-500"><span class="h-2.5 w-2.5 rounded-full bg-violet-500"></span>Сборники</div><div class="mt-1 font-semibold">{{ $money($summary['collections_margin']) }}</div></div></div>
                </div>
            </x-filament::section>
        </div>

        <p class="text-xs text-gray-500">Показатели отражают расчётную экономику печати по сохранённым данным. Доставка и прочие расходы не включены. Сборники без заданного cost_price не входят в маржу.</p>
    </div>

</x-filament-panels::page>
