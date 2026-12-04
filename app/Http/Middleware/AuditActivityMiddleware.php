<?php

namespace App\Http\Middleware;

use App\Services\AuditActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class AuditActivityMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        // Remember who made this request before the controller handles it.
        $user = $request->user();
        $tagDatabaseWrites = in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            && DB::connection()->getDriverName() === 'pgsql';

        if ($tagDatabaseWrites) {
            DB::select("select set_config('skedyul.audit_source', ?, false)", ['laravel']);
        }

        try {
            $response = $next($request);

            // Only record signed-in users changing data; page views are not written as activity logs.
            if (!$user || !in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                return $response;
            }

            $route = $request->route();
            $target = $route?->getName() ?: trim($request->path(), '/');
            $targetId = null;
            foreach ($route?->parameters() ?? [] as $parameter) {
                $candidate = is_object($parameter) && method_exists($parameter, 'getRouteKey')
                    ? (string) $parameter->getRouteKey()
                    : (string) $parameter;
                if (Str::isUuid($candidate)) {
                    $targetId = $candidate;
                    break;
                }
            }
            $action = match ($request->method()) {
                'POST' => 'Created / Submitted',
                'PUT', 'PATCH' => 'Updated',
                'DELETE' => 'Deleted',
            };
            $status = $response->getStatusCode();
            $role = Str::headline($user->usr_role ?? 'user');
            // Keep the HTTP result and a short JSON error so admins can see why a save failed.
            $description = "Role: {$role}; Route: {$target}; HTTP {$status}";
            if ($status >= 400) {
                $reason = $this->failureReason($response);
                if ($reason !== null) {
                    $description .= '; Reason: ' . $reason;
                }
            }

            AuditActivityLogger::record(
                $user,
                $status >= 400 ? "Failed {$action}" : $action,
                $target,
                $description,
                $request->ip(),
                $targetId
            );

            return $response;
        } finally {
            if ($tagDatabaseWrites) {
                try {
                    DB::select("select set_config('skedyul.audit_source', ?, false)", ['']);
                } catch (\Throwable $exception) {
                    Log::warning('Unable to clear the audit source marker.', ['message' => $exception->getMessage()]);
                }
            }
        }
    }

    private function failureReason(Response $response): ?string
    {
        if (!str_contains(strtolower((string) $response->headers->get('Content-Type')), 'json')) {
            return null;
        }

        $payload = json_decode((string) $response->getContent(), true);
        if (!is_array($payload)) {
            return null;
        }

        $messages = [];
        if (isset($payload['message']) && is_string($payload['message'])) {
            $messages[] = $payload['message'];
        }
        if (isset($payload['errors']) && is_array($payload['errors'])) {
            foreach ($payload['errors'] as $fieldMessages) {
                foreach ((array) $fieldMessages as $message) {
                    if (is_string($message)) {
                        $messages[] = $message;
                    }
                }
            }
        }

        $reason = trim(implode(' ', array_unique($messages)));
        return $reason === '' ? null : mb_substr($reason, 0, 500);
    }
}
