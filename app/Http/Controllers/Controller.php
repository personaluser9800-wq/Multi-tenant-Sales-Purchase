<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;

abstract class Controller
{
    use AuthorizesRequests;

    protected function redirectToReturnUrl(string $fallbackRoute, mixed $fallbackParameters = []): RedirectResponse
    {
        return redirect()->to($this->safeReturnUrl($fallbackRoute, $fallbackParameters));
    }

    protected function safeReturnUrl(string $fallbackRoute, mixed $fallbackParameters = []): string
    {
        $candidate = (string) request()->input('return_url', request()->query('return_url', ''));
        $fallback = route($fallbackRoute, $fallbackParameters);

        if ($candidate === '') {
            return $fallback;
        }

        $parts = parse_url($candidate);
        if ($parts === false) {
            return $fallback;
        }

        if (! isset($parts['host'])) {
            return str_starts_with($candidate, '/') && ! str_starts_with($candidate, '//')
                ? $candidate
                : $fallback;
        }

        $scheme = (string) ($parts['scheme'] ?? request()->getScheme());
        if (! in_array($scheme, ['http', 'https'], true)) {
            return $fallback;
        }

        return hash_equals(request()->getHost(), (string) $parts['host'])
            ? $candidate
            : $fallback;
    }
}
