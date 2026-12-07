<?php

namespace App\Actions;

use App\Enums\AccountAccessAction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManageMemberAccount
{
    public const PERMISSION = 'accounts.manage-member-access';

    public function execute(User $actor, User $subject, AccountAccessAction $action): ?string
    {
        return DB::transaction(function () use ($actor, $subject, $action): ?string {
            $subject = User::query()->whereKey($subject->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($actor->hasPermission(self::PERMISSION)
                && ! $actor->is($subject)
                && $subject->isOrdinaryMemberAccount(), 403);

            $mustBeSuspended = $action === AccountAccessAction::Reactivate;
            if ($subject->isSuspended() !== $mustBeSuspended) {
                throw ValidationException::withMessages(['action' => __('account-access.invalid_state')]);
            }

            $suspending = $action === AccountAccessAction::Suspend;
            $password = Str::password(24, symbols: false);
            $subject->suspended_at = $suspending ? now() : null;
            $subject->two_factor_secret = null;
            $subject->two_factor_recovery_codes = null;
            $subject->two_factor_confirmed_at = null;
            $subject->replacePassword($password, temporary: true);
            $subject->passkeys()->delete();

            if ($subject->email !== null) {
                Password::broker()->deleteToken($subject);
            }

            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table(config()->string('session.table'))
                    ->where('user_id', $subject->getKey())
                    ->delete();
            }

            DB::table('account_access_events')->insert([
                'actor_id' => $actor->getKey(),
                'subject_id' => $subject->getKey(),
                'action' => $action->value,
                'occurred_at' => now(),
            ]);

            return $suspending ? null : $password;
        });
    }
}
