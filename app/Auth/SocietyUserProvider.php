<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use SensitiveParameter;

class SocietyUserProvider extends EloquentUserProvider
{
    /** @param array<string, mixed> $credentials */
    public function retrieveByCredentials(#[SensitiveParameter] array $credentials): ?Authenticatable
    {
        $login = $credentials['email'] ?? null;

        if (array_key_exists('email', $credentials) && $login === null) {
            return null;
        }

        if (! is_string($login) || ! array_key_exists('password', $credentials)) {
            return parent::retrieveByCredentials($credentials);
        }

        $identifier = LoginIdentifier::parse($login);

        if ($identifier === null) {
            return null;
        }

        unset($credentials['email']);
        $credentials[$identifier['column']] = $identifier['value'];

        return parent::retrieveByCredentials($credentials);
    }
}
