<?php
namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SupabaseData
{
    private function request(?string $token = null, bool $admin = false)
    {
        $url = rtrim((string) config('supabase.url'), '/');
        $key = $admin ? (string) config('supabase.secret_key') : (string) config('supabase.key');
        if (!$url || !$key) {
            $message = $admin
                ? 'SUPABASE_URL or SUPABASE_SECRET_KEY is not configured.'
                : 'SUPABASE_URL or SUPABASE_PUBLISHABLE_KEY is not configured.';
            throw new SupabaseApiException('configure', 'supabase', null, null, $message);
        }
        $request = Http::acceptJson()->asJson()->timeout(20)->withHeaders(['apikey' => $key, 'Prefer' => 'return=representation']);
        if ($admin) return $request->withToken($key);
        return $token ? $request->withToken($token) : $request;
    }

    private function execute(string $operation, string $table, callable $request): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException $exception) {
            $message = 'The Supabase connection failed before a response was received.';
            Log::error('Supabase REST request failed.', $this->failureContext(
                $operation,
                $table,
                null,
                null,
                $message
            ));

            throw new SupabaseApiException($operation, $table, null, null, $message, $exception);
        } catch (SupabaseApiException $exception) {
            $diagnostic = $this->safeDiagnostic($exception->diagnosticMessage);
            Log::error('Supabase REST request failed.', $this->failureContext(
                $operation,
                $table,
                null,
                null,
                $diagnostic
            ));

            throw new SupabaseApiException($operation, $table, null, null, $diagnostic, $exception);
        }

        if ($response->failed()) {
            $body = $response->json();
            $code = data_get($body, 'code');
            $message = (string) (data_get($body, 'message') ?? data_get($body, 'error') ?? 'Supabase rejected the request.');
            $diagnostic = $this->safeDiagnostic($message);
            $httpStatus = $response->status();
            $safeCode = is_string($code) ? $code : null;

            Log::error('Supabase REST request failed.', $this->failureContext(
                $operation,
                $table,
                $httpStatus,
                $safeCode,
                $diagnostic,
                $this->safeDiagnostic((string) data_get($body, 'details', ''))
            ));

            throw new SupabaseApiException(
                $operation,
                $table,
                $httpStatus,
                $safeCode,
                $diagnostic
            );
        }

        return $response;
    }

    private function failureContext(
        string $operation,
        string $table,
        ?int $httpStatus,
        ?string $code,
        string $message,
        string $details = ''
    ): array {
        $request = app()->bound('request') ? app('request') : null;
        $route = $request?->route();
        $path = $request?->path();
        if (is_string($path)) {
            $path = preg_replace(
                '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i',
                '{id}',
                $path
            ) ?? $path;
        }

        $caller = null;
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10) as $frame) {
            $class = $frame['class'] ?? '';
            if ($class !== self::class && (
                str_starts_with($class, 'App\\Http\\Controllers\\')
                || str_starts_with($class, 'App\\Services\\')
            )) {
                $caller = $class.'::'.($frame['function'] ?? 'unknown');
                break;
            }
        }

        return array_filter([
            'operation' => $operation,
            'table' => $table,
            'http_status' => $httpStatus,
            'supabase_code' => $code,
            'message' => $message,
            'details' => $details !== '' ? $details : null,
            'route_name' => $route?->getName(),
            'request_path' => is_string($path) ? '/'.ltrim($path, '/') : null,
            'caller' => $caller,
        ], fn ($value) => $value !== null);
    }

    private function safeDiagnostic(string $message): string
    {
        $message = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[redacted email]', $message) ?? $message;
        $message = preg_replace('/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/i', '[redacted id]', $message) ?? $message;
        $message = preg_replace('/\beyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\b/', '[redacted token]', $message) ?? $message;
        $message = preg_replace('/\bBearer\s+\S+/i', 'Bearer [redacted]', $message) ?? $message;

        return mb_substr($message, 0, 500);
    }

    public function select(string $table, array $query = [], ?string $token = null): array
    {
        $response = $this->execute('select', $table, fn () => $this->request($token)->get(rtrim(config('supabase.url'), '/').'/rest/v1/'.$table, $query));
        return $response->json() ?? [];
    }
    public function count(string $table, array $query = [], ?string $token = null): int
    {
        $response = $this->execute('count', $table, fn () => $this->request($token)
            ->withHeaders(['Prefer'=>'count=exact','Range'=>'0-0'])
            ->get(rtrim(config('supabase.url'), '/').'/rest/v1/'.$table, $query));
        if (!preg_match('/\/(\d+)$/', (string) $response->header('Content-Range'), $matches)) {
            throw new RuntimeException('The database did not return a valid row count for '.$table.'.');
        }
        return (int) $matches[1];
    }
    public function insert(string $table, array $payload, string $token): array
    {
        $response = $this->execute('insert', $table, fn () => $this->request($token)->post(rtrim(config('supabase.url'), '/').'/rest/v1/'.$table, $payload));
        return $response->json() ?? [];
    }
    public function update(string $table, array $query, array $payload, string $token): array
    {
        $response = $this->execute('update', $table, fn () => $this->request($token)->withOptions(['query' => $query])->patch(rtrim(config('supabase.url'), '/').'/rest/v1/'.$table, $payload));
        return $response->json() ?? [];
    }

    public function adminRpc(string $function, array $payload = []): array
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $function)) throw new RuntimeException('Invalid database function name.');
        $response = $this->execute('rpc:'.$function, 'rpc', fn () => $this->request(null, true)->post(rtrim(config('supabase.url'), '/').'/rest/v1/rpc/'.$function, $payload));
        $body = $response->json();
        return is_array($body) ? $body : ['result'=>$body];
    }

    public function adminSelect(string $table, array $query = []): array
    {
        $response = $this->execute('admin.select', $table, fn () => $this->request(null, true)->get(rtrim(config('supabase.url'), '/').'/rest/v1/'.$table, $query));
        return $response->json() ?? [];
    }
    public function adminUpdate(string $table, array $query, array $payload): array
    {
        $response = $this->execute('admin.update', $table, fn () => $this->request(null, true)->withOptions(['query' => $query])->patch(rtrim(config('supabase.url'), '/').'/rest/v1/'.$table, $payload));
        return $response->json() ?? [];
    }

    public function adminDelete(string $table, array $query): array
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) throw new RuntimeException('Invalid table name.');
        $response = $this->execute('admin.delete', $table, fn () => $this->request(null, true)->withOptions(['query'=>$query])->delete(rtrim(config('supabase.url'), '/').'/rest/v1/'.$table));
        return $response->json() ?? [];
    }

    public function adminInsert(string $table, array $payload): array
    {
        $response = $this->execute('admin.insert', $table, fn () => $this->request(null, true)->post(rtrim(config('supabase.url'), '/').'/rest/v1/'.$table, $payload));
        return $response->json() ?? [];
    }
}
