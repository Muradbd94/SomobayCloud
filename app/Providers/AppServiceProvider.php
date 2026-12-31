<?php

namespace App\Providers;

use App\Actions\ManageMemberAccount;
use App\Actions\ManageRoleAccess;
use App\Actions\ProvisionAccount;
use App\Auth\SocietyUserProvider;
use App\Http\Controllers\Settings\ContributionPolicyController;
use App\Http\Controllers\Settings\MembershipApplicationController;
use App\Http\Controllers\Settings\MembershipReviewController;
use App\Http\Controllers\Settings\RegistrationReviewController;
use App\Http\Controllers\Settings\SocietyProfileController;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        Auth::provider('society-users', fn ($app, array $config) => (new SocietyUserProvider($app['hash'], $config['model']))
            ->withQuery(fn ($query) => $query->whereNull('suspended_at')));
        Gate::define('permission', fn (User $user, string $code): bool => $user->hasPermission($code));
        Gate::define(ManageMemberAccount::PERMISSION, fn (User $user): bool => $user->hasPermission(ManageMemberAccount::PERMISSION));
        Gate::define(ManageRoleAccess::PERMISSION, fn (User $user): bool => $user->hasPermission(ManageRoleAccess::PERMISSION));
        Gate::define(ProvisionAccount::PERMISSION, fn (User $user): bool => $user->hasPermission(ProvisionAccount::PERMISSION));
        Gate::define(ContributionPolicyController::PERMISSION, fn (User $user): bool => $user->hasPermission(ContributionPolicyController::PERMISSION));
        Gate::define(MembershipApplicationController::PERMISSION, fn (User $user): bool => $user->hasPermission(MembershipApplicationController::PERMISSION));
        Gate::define(MembershipReviewController::PERMISSION, fn (User $user): bool => $user->hasPermission(MembershipReviewController::PERMISSION));
        Gate::define(MembershipReviewController::VIEW, fn (User $user): bool => $user->hasPermission(MembershipApplicationController::PERMISSION)
            || $user->hasPermission(MembershipReviewController::PERMISSION));
        Gate::define(SocietyProfileController::PERMISSION, fn (User $user): bool => $user->hasPermission(SocietyProfileController::PERMISSION));
        Gate::define(RegistrationReviewController::PERMISSION, fn (User $user): bool => $user->hasPermission(RegistrationReviewController::PERMISSION));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        $tunnelUrl = config('app.tunnel_url');

        if (is_string($tunnelUrl)
            && ! app()->isProduction()
            && ! app()->runningInConsole()
            && parse_url($tunnelUrl, PHP_URL_HOST) === request()->getHost()) {
            URL::forceRootUrl($tunnelUrl);
            URL::forceScheme('https');
        }

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
