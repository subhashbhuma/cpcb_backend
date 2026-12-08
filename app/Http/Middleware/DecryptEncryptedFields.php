<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DecryptEncryptedFields
{
    protected const BASE64_PREFIX = 'B64::';

    /**
     * Fields to automatically Base64-decode when prefixed by the client wrapper.
     */
    protected array $encryptedFields = [
        'description',
        'description_hi',
        'answer',
        'answer_hi',
        'content',
        'content_hi',
        'embed_code',
        'icon_png',
        'title',
        'title_hi'
    ];

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH'], true)) {
            $input = $request->isJson()
                ? $request->json()->all()
                : $request->request->all();

            $changed = false;
            $invalidPayload = false;

            array_walk_recursive($input, function (&$value, $key) use (&$changed, &$invalidPayload) {
                if (
                    in_array($key, $this->encryptedFields, true)
                    && is_string($value)
                    && str_starts_with($value, self::BASE64_PREFIX)
                ) {
                    $encoded = substr($value, strlen(self::BASE64_PREFIX));
                    $decoded = base64_decode($encoded, true);

                    if ($decoded === false || !mb_check_encoding($decoded, 'UTF-8')) {
                        $invalidPayload = true;
                        return;
                    }

                    $value = $decoded;
                    $changed = true;
                }
            });

            if ($invalidPayload) {
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Invalid encoded payload.',
                    ], 400);
                }

                abort(400, 'Invalid encoded payload.');
            }

            if ($changed) {
                $request->replace($input);
            }
        }

        return $next($request);
    }
}
