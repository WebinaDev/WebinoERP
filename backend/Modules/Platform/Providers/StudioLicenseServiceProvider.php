<?php

namespace Modules\Platform\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Platform\Http\Controllers\StudioLicenseController;
use Modules\Platform\Http\Middleware\StudioLicenseOperatorToken;
use Modules\Platform\Services\StudioLicense\StudioLicenseSecrets;

/**
 * platform.studio-license: WebinaStudio licence issuer on webina.dev (P2-T2).
 * Routes deliberately sit OUTSIDE the `api` middleware group so the response
 * is the raw contract shape {license: <envelope>} (no ApiResponseFormatter,
 * no cookie auth, no X-Requested-With requirement).
 */
class StudioLicenseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(module_path('Platform', 'Config/studio_license.php'), 'studio_license');
        $this->app->singleton(StudioLicenseSecrets::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                \Modules\Platform\Console\StudioLicense\KeygenCommand::class,
                \Modules\Platform\Console\StudioLicense\TenantCommand::class,
                \Modules\Platform\Console\StudioLicense\MintCommand::class,
            ]);
        }
        if (! config('studio_license.enabled')) {
            return;
        }
        Route::prefix('api/v1/licenses')->middleware(['throttle:120,1'])->group(function () {
            Route::get('keys', [StudioLicenseController::class, 'keys']);
            Route::middleware([StudioLicenseOperatorToken::class])->group(function () {
                Route::post('check', [StudioLicenseController::class, 'check']);
                Route::post('issue', [StudioLicenseController::class, 'issue']);
                Route::post('renew', [StudioLicenseController::class, 'renew']);
                Route::post('revoke', [StudioLicenseController::class, 'revoke']);
            });
        });
    }
}
