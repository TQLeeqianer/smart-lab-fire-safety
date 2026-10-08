<?php

namespace App\Services;

use Google\Auth\ApplicationDefaultCredentials;
use RuntimeException;

class FcmAccessTokenProvider
{
    public function token(): string
    {
        $configured = config('services.firebase.access_token');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        $credentials = ApplicationDefaultCredentials::getCredentials('https://www.googleapis.com/auth/firebase.messaging');
        $token = $credentials->fetchAuthToken()['access_token'] ?? null;
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Unable to obtain a Firebase OAuth access token.');
        }

        return $token;
    }
}
