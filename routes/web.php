<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AtributoController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PedidoController;
use App\Http\Controllers\ProdutoController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\ThemeController;
use App\Http\Controllers\ErpApiController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\PixPaymentController;
use App\Http\Controllers\CatalogoController;
use App\Http\Controllers\CounponsController;
use App\Http\Controllers\GrupoController;
use App\Http\Controllers\SuperAdminController;
use App\Http\Controllers\SuperAdminCrmController;
use App\Http\Controllers\SuperAdminProspectingCampaignController;
use App\Http\Controllers\LayoutController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Super Admin Routes (Exclusivo para davisoaresgigante@gmail.com)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'superadmin'])->prefix('superadmin')->name('superadmin.')->group(function () {
    Route::get('/', [SuperAdminController::class, 'index'])->name('index');
    Route::get('/users/{user}', [SuperAdminController::class, 'showUser'])->name('users.show');
    Route::patch('/users/{user}/activate-unlimited', [SuperAdminController::class, 'activateUnlimited'])->name('users.activate-unlimited');
    Route::patch('/users/{user}/deactivate', [SuperAdminController::class, 'deactivateUser'])->name('users.deactivate');
    Route::delete('/users/{user}/products', [SuperAdminController::class, 'deleteProducts'])->name('users.delete-products');
    Route::delete('/users/{user}/pedidos', [SuperAdminController::class, 'deletePedidos'])->name('users.delete-pedidos');
    Route::delete('/users/{user}/grupos', [SuperAdminController::class, 'deleteGrupos'])->name('users.delete-grupos');
    Route::delete('/users/{user}/catalogos', [SuperAdminController::class, 'deleteCatalogos'])->name('users.delete-catalogos');
    Route::delete('/users/{user}/atributos', [SuperAdminController::class, 'deleteAtributos'])->name('users.delete-atributos');
    Route::delete('/users/{user}/wipe', [SuperAdminController::class, 'wipeAll'])->name('users.wipe');
    Route::delete('/users/{user}/account', [SuperAdminController::class, 'deleteUserAccount'])->name('users.delete-account');

    // CRM de Prospecção
    Route::prefix('crm')->name('crm.')->group(function () {
        Route::prefix('campaigns')->name('campaigns.')->controller(SuperAdminProspectingCampaignController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{campaign}', 'show')->name('show')->whereNumber('campaign');
            Route::post('/{campaign}/approve', 'approve')->name('approve')->whereNumber('campaign');
            Route::post('/{campaign}/finish', 'finish')->name('finish')->whereNumber('campaign');
        });

        Route::controller(SuperAdminCrmController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/export', 'export')->name('export');
            Route::get('/{contact}', 'show')->name('show')->whereNumber('contact');
            Route::get('/{contact}/edit', 'edit')->name('edit')->whereNumber('contact');
            Route::put('/{contact}', 'update')->name('update')->whereNumber('contact');
        });
    });
});

/*
|--------------------------------------------------------------------------
| Rotas Públicas do Catálogo (Compartilhadas entre Subdomínio e Variante)
|--------------------------------------------------------------------------
*/

if (!function_exists('registerPublicCatalogRoutes')) {
    function registerPublicCatalogRoutes($isVariant = false) {
        $prefix = $isVariant ? 'variant.' : '';

        Route::controller(ProdutoController::class)->group(function () use ($prefix) {
            Route::get('/produtos', 'index')->name($prefix . 'products.index');
            Route::get('/produtos/{product}', 'show')->name($prefix . 'products.show');
            Route::post('/produtos/search', 'search')->name($prefix . 'products.search');
        });

        Route::controller(CartController::class)->prefix('cart')->name($prefix . 'cart.')->group(function () {
            Route::get('/index', 'index')->name('index');
            Route::post('/add/{id}', 'add')->name('add');
            Route::get('/remove/{id}', 'remove')->name('remove');
            Route::post('/update', 'update')->name('update');
            Route::get('/clear', 'clear')->name('clear');
        });

        Route::match(['get', 'post'], '/pedido-finalizar', [PedidoController::class, 'finalizar'])->name($prefix . 'order.finished');
    }
}

/*
|--------------------------------------------------------------------------
| 1. Rotas de Variante de Catálogo (Domínio Principal com Hash)
|--------------------------------------------------------------------------
*/
$appDomain = config('app.domain', env('APP_DOMAIN', 'lvh.me'));

Route::domain($appDomain)->prefix('{hash}')->where(['hash' => '[a-zA-Z0-9]{12}'])->middleware(['tenant'])->group(function () {
    Route::get('/', fn ($hash) => redirect()->route('variant.products.index', ['hash' => $hash]));
    registerPublicCatalogRoutes(true);
});

/*
|--------------------------------------------------------------------------
| 2. Rotas de Subdomínio do Tenant (SEO, Catálogo e Área Administrativa)
|--------------------------------------------------------------------------
*/
Route::domain('{slug}.' . $appDomain)->group(function () {
    Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('tenant.sitemap');
    Route::get('/robots.txt', [SeoController::class, 'robotsTenant'])->name('tenant.robots');
});

Route::domain('{slug}.' . $appDomain)->middleware(['tenant'])->group(function () {
    Route::get('/', fn () => redirect()->route('products.index', [], 301));

    // Catálogo público no subdomínio
    registerPublicCatalogRoutes(false);

    // Área Administrativa do Lojista
    Route::middleware(['auth', 'tenant.member', 'subscription.active', 'password.reset.forced'])->group(function () {

        Route::prefix('dashboard')->group(function () {
            Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');
            Route::get('/api-docs', [AdminController::class, 'apiDocs'])->name('admin.api-docs');
            Route::get('/products', [AdminController::class, 'getAllProducts'])->name('admin.products');
            Route::patch('/update-slug', [AdminController::class, 'gerarSlugUnicoPost'])->name('slug.update');
            Route::patch('/token-api', [AdminController::class, 'gerarTokenAPI'])->name('token.get');

            Route::controller(PedidoController::class)->group(function () {
                Route::get('/pedidos', 'index')->name('order.index');
                Route::get('/pedidos/buscar', 'search')->name('order.search');
                Route::get('/pedidos/{id}', 'show')->name('order.show')->whereNumber('id');
            });

            Route::controller(ThemeController::class)->group(function () {
                Route::get('/theme', 'index')->name('theme.index');
                Route::post('/update-theme', 'themeUpdate')->name('theme.update');
            });

            Route::controller(LayoutController::class)->group(function () {
                Route::get('/layout-mobile', 'index')->name('layout.index');
                Route::post('/layout-mobile', 'update')->name('layout.update');
            });
        });

        // Alternar status (Ativo/Inativo) de Produto
        Route::patch('/products/{product}/toggle-status', [ProdutoController::class, 'toggleStatus'])->name('products.toggle-status');

        // CRUD de Produtos e Atributos (Apenas Clientes Diretos)
        Route::middleware(['client.direct'])->group(function () {
            Route::resource('products', ProdutoController::class)->except(['index', 'show', 'destroy']);
            Route::delete('/products/delete/{product}', [ProdutoController::class, 'destroy'])->name('products.destroy');
            Route::delete('/products/images/{image}', [ProdutoController::class, 'destroyImage'])->name('products.image.destroy');
            Route::post('/products/{product}/reorder-images', [ProdutoController::class, 'reorderImages'])->name('products.images.reorder');
            Route::post('/products/{product}/update-image', [ProdutoController::class, 'uploadImage'])->name('products.image.upload');

            // CRUD de Atributos
            Route::resource('atributos', AtributoController::class)->only(['index', 'store', 'destroy']);
        });

        // CRUD de Catálogos Promocionais
        Route::resource('catalogos', CatalogoController::class)->except(['show', 'create', 'edit']);

        // CRUD de Grupos (Categorias)
        Route::post('/grupos/{grupo}/sync-products', [GrupoController::class, 'syncProducts'])->name('grupos.sync-products');
        Route::resource('grupos', GrupoController::class)->except(['show', 'create', 'edit']);

        // Perfil do Usuário
        Route::controller(ProfileController::class)->prefix('profile')->name('profile.')->group(function () {
            Route::get('/', 'edit')->name('edit');
            Route::patch('/', 'update')->name('update');
            Route::delete('/', 'destroy')->name('destroy');
        });
    });
});

/*
|--------------------------------------------------------------------------
| 3. Rotas do Domínio Principal (Pagamentos, Onboarding e Home)
|--------------------------------------------------------------------------
*/
Route::domain($appDomain)->group(function () {
    Route::get('/robots.txt', [SeoController::class, 'robotsMain'])->name('robots');
    Route::get('/', [HomeController::class, 'home'])->name('home');
    Route::get('/plans', [HomeController::class, 'plans'])->name('plans');
    Route::get('/loja-indisponivel', fn () => view('errors.loja-indisponivel'))->name('loja-indisponivel');
    Route::resource('counpons', CounponsController::class)->middleware(['auth']);
    Route::post('validar-cupom', [CounponsController::class, 'validar'])->name('counpons.validate')->middleware(['auth']);
});

// Fluxo de pagamento e gestão de assinaturas (Acessível de qualquer subdomínio ou ambiente local)
Route::middleware(['auth', 'verified'])->group(function () {
    Route::middleware(['payment.incomplete'])->group(function () {
        Route::get('/pagamento/pendente', [SubscriptionController::class, 'pending'])->name('pagamento.pending');
        Route::post('/pagamento/gerar', [SubscriptionController::class, 'generate'])->name('pagamento.generate');
        Route::get('/pagamento/checkout', [SubscriptionController::class, 'checkout'])->name('pagamento.checkout');
        Route::get('/pagamento/status', [SubscriptionController::class, 'checkStatus'])->name('pagamento.status');
        Route::post('/pagamento/simular', [SubscriptionController::class, 'simulateSuccess'])->name('pagamento.simulate');
    });

    // Gestão e Renovação de Assinatura
    Route::get('/assinatura/renovar', [SubscriptionController::class, 'renew'])->name('subscription.renew');
    Route::post('/assinatura/cancelar', [SubscriptionController::class, 'cancel'])->name('subscription.cancel');

    // Status da Assinatura (Unificado)
    Route::get('/subscription/success', [AdminController::class, 'subscriptionSuccess'])->name('subscription.success');
    Route::get('/subscription/pending', [AdminController::class, 'subscriptionPending'])->name('subscription.pending');
});

/*
|--------------------------------------------------------------------------
| 4. Endpoints de API (ERP Webhook Onboarding & Sincronização)
|--------------------------------------------------------------------------
*/
Route::post('/api/erp/onboarding', [ErpApiController::class, 'onboarding'])->name('api.erp.onboarding');
Route::post('/api/asaas/webhook', [SubscriptionController::class, 'webhook'])->name('api.asaas.webhook');
Route::post('/api/payments/pix/webhook', [SubscriptionController::class, 'webhook'])->name('api.payments.pix.webhook');

Route::middleware(['api.token'])->prefix('api')->group(function () {
    Route::post('/products/sync', [ErpApiController::class, 'syncProducts'])->name('api.products.sync');
    Route::delete('/products/sync/{erp_id}', [ErpApiController::class, 'deleteProduct'])->name('api.products.delete');
});

require __DIR__.'/auth.php';
