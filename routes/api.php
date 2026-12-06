<?php

use App\Http\Controllers\Api\V1\Admin\AdminAccessRequestController;
use App\Http\Controllers\Api\V1\Admin\AdminOverviewController;
use App\Http\Controllers\Api\V1\Admin\AdminPartnerController;
use App\Http\Controllers\Api\V1\Admin\AdminWorkspaceController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\CreditController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\IntelligenceController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\OpportunityController;
use App\Http\Controllers\Api\V1\PartnerController;
use App\Http\Controllers\Api\V1\PipelineController;
use App\Http\Controllers\Api\V1\PublicAccessRequestController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\SiteController;
use App\Http\Controllers\Api\V1\TaskController;
use Illuminate\Support\Facades\Route;

foreach (['product', 'company', 'search', 'result', 'opportunity', 'task', 'managedWorkspace', 'accessRequest', 'site', 'message', 'conversion'] as $param) {
    Route::pattern($param, '[0-9]+');
}

Route::prefix('v1')->middleware('throttle:api')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

    // Landing page publica: solicitar acesso (sem login; limite por IP).
    Route::post('public/access-requests', [PublicAccessRequestController::class, 'store'])->middleware('throttle:access-request');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::post('auth/password', [AuthController::class, 'changePassword'])->middleware('throttle:password');

        // Operacao da plataforma (somente superadmin; para os demais responde 404).
        Route::prefix('admin')->middleware('superadmin')->group(function () {
            Route::get('overview', [AdminOverviewController::class, 'show']);
            Route::get('workspaces', [AdminWorkspaceController::class, 'index']);
            Route::post('workspaces', [AdminWorkspaceController::class, 'store']);
            Route::get('workspaces/{managedWorkspace}', [AdminWorkspaceController::class, 'show']);
            Route::patch('workspaces/{managedWorkspace}', [AdminWorkspaceController::class, 'update']);
            Route::post('workspaces/{managedWorkspace}/credits', [AdminWorkspaceController::class, 'grantCredits']);
            Route::get('access-requests', [AdminAccessRequestController::class, 'index']);
            Route::patch('access-requests/{accessRequest}', [AdminAccessRequestController::class, 'update']);

            // Programa de parceiros: catalogo de SaaS parceiros e extrato de comissoes.
            Route::get('partner-products', [AdminPartnerController::class, 'products']);
            Route::post('partner-products', [AdminPartnerController::class, 'storeProduct']);
            Route::patch('partner-products/{product}', [AdminPartnerController::class, 'updateProduct']);
            Route::get('referral-conversions', [AdminPartnerController::class, 'conversions']);
            Route::post('referral-conversions', [AdminPartnerController::class, 'storeConversion']);
            Route::post('referral-conversions/{conversion}/transition', [AdminPartnerController::class, 'transition']);
        });

        Route::prefix('workspaces/{workspace}')->middleware('workspace')->group(function () {
            Route::get('dashboard', [DashboardController::class, 'show']);

            // Programa de parceiros (assinante): catalogo com link de indicacao e extrato
            Route::get('partners/products', [PartnerController::class, 'products']);
            Route::get('partners/statement', [PartnerController::class, 'statement']);

            // Catalogo
            Route::get('catalog/products', [ProductController::class, 'index']);
            Route::post('catalog/products', [ProductController::class, 'store']);
            Route::get('catalog/products/{product}', [ProductController::class, 'show']);
            Route::patch('catalog/products/{product}', [ProductController::class, 'update']);

            // Radar de empresas
            Route::get('companies', [CompanyController::class, 'index']);
            Route::post('companies', [CompanyController::class, 'store']);
            Route::post('companies/import', [CompanyController::class, 'import']);
            Route::get('companies/{company}', [CompanyController::class, 'show']);
            Route::patch('companies/{company}', [CompanyController::class, 'update']);

            Route::post('searches/estimate', [SearchController::class, 'estimate']);
            Route::get('searches', [SearchController::class, 'index']);
            Route::post('searches', [SearchController::class, 'store']);
            Route::get('searches/{search}', [SearchController::class, 'show']);
            Route::get('searches/{search}/results', [SearchController::class, 'results']);
            Route::post('searches/{search}/results/{result}/resolve', [SearchController::class, 'resolve']);

            // Inteligencia comercial
            Route::post('companies/{company}/audits', [IntelligenceController::class, 'storeAudit']);
            Route::get('companies/{company}/intelligence', [IntelligenceController::class, 'show']);
            Route::post('companies/{company}/intelligence/recalculate', [IntelligenceController::class, 'recalculate']);

            // CRM
            Route::get('pipelines', [PipelineController::class, 'index']);
            Route::get('opportunities', [OpportunityController::class, 'index']);
            Route::post('opportunities', [OpportunityController::class, 'store']);
            Route::get('opportunities/{opportunity}', [OpportunityController::class, 'show']);
            Route::patch('opportunities/{opportunity}', [OpportunityController::class, 'update']);
            Route::patch('opportunities/{opportunity}/stage', [OpportunityController::class, 'stage']);
            Route::post('opportunities/{opportunity}/notes', [OpportunityController::class, 'note']);
            Route::get('tasks', [TaskController::class, 'index']);
            Route::post('tasks', [TaskController::class, 'store']);
            Route::patch('tasks/{task}', [TaskController::class, 'update']);

            // Fabrica de sites (motor Producao)
            Route::get('site-templates', [SiteController::class, 'templates']);
            Route::get('sites', [SiteController::class, 'index']);
            Route::post('sites', [SiteController::class, 'store']);
            Route::post('sites/bulk', [SiteController::class, 'bulk']);
            Route::get('sites/{site}', [SiteController::class, 'show']);
            Route::patch('sites/{site}', [SiteController::class, 'update']);
            Route::delete('sites/{site}', [SiteController::class, 'destroy']);
            Route::post('sites/{site}/regenerate', [SiteController::class, 'regenerate']);
            Route::post('sites/{site}/publish', [SiteController::class, 'publish']);
            Route::post('sites/{site}/unpublish', [SiteController::class, 'unpublish']);
            Route::get('sites/{site}/messages', [SiteController::class, 'messages']);
            Route::post('sites/{site}/messages', [SiteController::class, 'composeMessage']);
            Route::post('sites/{site}/messages/{message}/sent', [SiteController::class, 'markSent']);
            Route::post('companies/{company}/opt-out', [SiteController::class, 'optOut']);

            Route::get('members', [MemberController::class, 'index']);

            // Administracao
            Route::get('credits', [CreditController::class, 'show']);
            Route::get('audit-logs', [AuditLogController::class, 'index']);
        });
    });
});
