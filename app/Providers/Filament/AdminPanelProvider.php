<?php

namespace App\Providers\Filament;

use App\Filament\Pages\StatDashboard;
use App\Filament\Pages\CostAnalysisDashboard;
use App\Filament\Pages\CdekShipments;
use App\Filament\Pages\CdekShipmentHistory;
use App\Filament\Pages\CdekPickupGroups;
use App\Filament\Pages\CdekCollectionShipment;
use App\Filament\Resources\Chat\Chats\ChatResource;
use App\Filament\Resources\Chat\MessageTemplates\MessageTemplatesResource;
use App\Filament\Resources\EmailMarketing\EmailCampaigns\EmailCampaignResource;
use App\Filament\Resources\EmailMarketing\EmailTemplates\EmailTemplateResource;
use App\Filament\Resources\EmailMarketing\EmailRecipientLists\EmailRecipientListResource;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Works\WorkResource;
use App\Filament\Resources\WorkComments\WorkCommentResource;
use App\Models\Chat\MessageTemplate;
use App\Models\EmailMarketing\EmailTemplate;
use App\Models\EmailMarketing\RecipientList;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use App\Filament\Resources\Collection\Collections\CollectionResource;
use App\Filament\Resources\ExtPromotions\ExtPromotionResource;
use App\Filament\Resources\InnerTasks\InnerTaskResource;
use App\Filament\Resources\OwnBook\OwnBooks\OwnBookResource;
use App\Filament\Resources\PrintOrder\LogisticCompanies\LogisticCompanyResource;
use App\Filament\Resources\PrintOrder\PrintingCompanies\PrintingCompanyResource;
use App\Filament\Resources\PrintOrder\PrintOrders\PrintOrderResource;
use App\Filament\Resources\Promocodes\PromocodeResource;
use App\Filament\Resources\SurveyCompleteds\SurveyCompletedResource;
use App\Filament\Resources\User\Users\UserResource;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Resources\Resource;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{

    private static function shielded(Resource|string $resourceClass): array
    {
        return collect($resourceClass::getNavigationItems())
            ->map(fn($item) => $item->visible(fn() => $resourceClass::canViewAny())
            )
            ->all();
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->sidebarCollapsibleOnDesktop()
            ->id('admin')
            ->path('admin')
            ->login()
            ->colors([
                'primary' => Color::Amber,
            ])
            ->navigation(function (NavigationBuilder $builder): NavigationBuilder {
                return $builder->items([
                    ...Dashboard::getNavigationItems(),
                    ...CostAnalysisDashboard::getNavigationItems(),

                    ...self::shielded(CollectionResource::class),
                    ...self::shielded(OwnBookResource::class),
                    ...self::shielded(ExtPromotionResource::class),
                    ...self::shielded(ChatResource::class),
                    ...self::shielded(PrintOrderResource::class),
                    ...self::shielded(UserResource::class),
                    ...self::shielded(InnerTaskResource::class),

                    NavigationItem::make('Email маркетинг')
                        ->url('/email-marketing/email-marketing/email-campaigns')
                        ->icon('heroicon-o-envelope')
                        ->visible(fn() => auth()->user()->hasAnyRole('admin|super_admin|secondary_admin'))
                        ->sort(50),
                    NavigationItem::make('Отправки СДЭК')
                        ->url(CdekShipmentHistory::getUrl())
                        ->icon('heroicon-o-clipboard-document-list')
                        ->visible(fn() => auth()->user()->hasAnyRole('admin|super_admin|secondary_admin')),
                    NavigationItem::make('Log Viewer')
                        ->url('/log-viewer')
                        ->icon('heroicon-o-code-bracket')
                        ->group('Настройки')
                        ->sort(999)
                        ->visible(fn() => auth()->user()->hasRole('admin|super_admin')),
                ])
                    ->groups([
                        NavigationGroup::make('Настройки')
                            ->collapsed()
                            ->items([
                                NavigationItem::make('Себестоимость изданий')
                                    ->url('/admin/cost-analysis-dashboard')
                                    ->icon('heroicon-o-chart-bar')
                                    ->visible(fn() => auth()->user()->hasAnyRole('admin|super_admin')),
                                NavigationItem::make('Нумерация страниц PDF')
                                    ->url('/admin/pdf-page-numbering')
                                    ->icon('heroicon-o-document-text')
                                    ->visible(fn() => auth()->user()->hasAnyRole('admin|super_admin|secondary_admin'))
                                    ->sort(60),
                                ...self::shielded(PromocodeResource::class),
                                ...self::shielded(SurveyCompletedResource::class),
                                ...self::shielded(LogisticCompanyResource::class),
                                ...self::shielded(PrintingCompanyResource::class),
                                ...self::shielded(MessageTemplatesResource::class),
                                ...self::shielded(RoleResource::class),
                                ...self::shielded(WorkResource::class),
                                NavigationItem::make('ИИ Панель')
                                    ->url('/ai-admin')
                                    ->icon('heroicon-o-sparkles')
                                    ->visible(fn() => auth()->user()->hasAnyRole('admin|super_admin|secondary_admin'))
                                    ->sort(50),
                                NavigationItem::make('Комментарии к произведениям')
                                    ->url('/admin/work-comments')
                                    ->icon(WorkCommentResource::getNavigationIcon())
                                    ->visible(fn() => WorkCommentResource::canViewAny()),
                            ]),
                    ]);
            })
            ->maxContentWidth('full')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([\App\Filament\Pages\Dashboard::class])
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->plugins([
                FilamentShieldPlugin::make(),
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
