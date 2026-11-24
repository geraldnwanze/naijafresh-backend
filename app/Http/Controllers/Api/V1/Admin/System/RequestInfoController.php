<?php

namespace App\Http\Controllers\Api\V1\Admin\System;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Shows how the platform's proxies presented this very request to the app: which
 * address the app picked as the visitor's, the connecting address, and the
 * forwarding headers. It exists to work out how to trust the proxy chain in front
 * of the app (Cloudflare, Render, the frontend Worker); it echoes only the
 * caller's own request, and never cookies or credentials.
 */
class RequestInfoController extends Controller
{
    /** Headers proxies are known to add, and nothing else. */
    private const FORWARDING_HEADERS = [
        'X-Forwarded-For',
        'X-Forwarded-Proto',
        'X-Forwarded-Host',
        'X-Forwarded-Port',
        'X-Real-IP',
        'Forwarded',
        'Via',
        'CF-Connecting-IP',
        'CF-Connecting-IPv6',
        'True-Client-IP',
        'CF-IPCountry',
        'CF-Ray',
        'CF-Worker',
        'Rndr-Id',
        'X-Render-Origin-Server',
        'User-Agent',
    ];

    public function __invoke(Request $request)
    {
        $headers = collect(self::FORWARDING_HEADERS)
            ->mapWithKeys(fn (string $name): array => [$name => $request->header($name)])
            ->filter(fn (?string $value): bool => $value !== null && $value !== '');

        return response()->json(['data' => [
            'seen_ip' => $request->ip(),
            'seen_ips' => $request->ips(),
            'remote_addr' => $request->server('REMOTE_ADDR'),
            'forwarded_for_entries' => collect(explode(',', (string) $request->header('X-Forwarded-For')))
                ->map(fn (string $entry): string => trim($entry))
                ->filter()
                ->values(),
            'headers' => $headers,
            'secure' => $request->isSecure(),
        ]]);
    }
}
