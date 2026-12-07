<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RecordSuccessfulSignIn
{
    public function __construct(private readonly Request $request) {}

    public function handle(Login $event): void
    {
        if ($event->guard !== 'web' || ! $event->user instanceof User) {
            return;
        }

        $event->user->loginHistory()->create([
            'occurred_at' => now(),
            'network' => $this->network($this->request->ip()),
            'via_remember' => Auth::guard('web')->viaRemember(),
        ]);
    }

    private function network(?string $ipAddress): ?string
    {
        $address = $ipAddress === null ? false : inet_pton($ipAddress);
        if ($address === false) {
            return null;
        }

        $length = strlen($address);
        $prefixBytes = $length === 4 ? 3 : 6;
        $prefix = inet_ntop(str_pad(substr($address, 0, $prefixBytes), $length, "\0"));

        return $prefix === false ? null : $prefix.'/'.($prefixBytes * 8);
    }
}
