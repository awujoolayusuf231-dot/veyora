<?php
namespace App\Services;
use Illuminate\Support\Facades\Http;
use RuntimeException;
class SupabaseData
{
    private function request(?string $token = null, bool $admin = false)
    {
        $url = rtrim((string) config('supabase.url'), '/');
        $key = $admin ? (string) config('supabase.secret_key') : (string) config('supabase.key');
        if (!$url || !$key) throw new RuntimeException($admin ? 'Supabase server secret key is missing. Add SUPABASE_SECRET_KEY to your local .env file.' : 'Supabase is not configured.');
        $request = Http::acceptJson()->asJson()->timeout(20)->withHeaders(['apikey' => $key, 'Prefer' => 'return=representation']);
        if ($admin) return $request->withToken($key);
        return $token ? $request->withToken($token) : $request;
    }
    public function select(string $table, array $query = [], ?string $token = null): array
    {
        $response = $this->request($token)->get(rtrim(config('supabase.url'), '/').'/rest/v1/'.$table, $query);
        if ($response->failed()) throw new RuntimeException($response->json('message') ?? 'Could not load '.$table.'.');
        return $response->json() ?? [];
    }
    public function count(string $table, array $query = [], ?string $token = null): int
    {
        $response = $this->request($token)
            ->withHeaders(['Prefer'=>'count=exact','Range'=>'0-0'])
            ->get(rtrim(config('supabase.url'), '/').'/rest/v1/'.$table, $query);
        if ($response->failed()) throw new RuntimeException($response->json('message') ?? 'Could not count '.$table.'.');
        if (!preg_match('/\/(\d+)$/', (string) $response->header('Content-Range'), $matches)) {
            throw new RuntimeException('The database did not return a valid row count for '.$table.'.');
        }
        return (int) $matches[1];
    }
    public function insert(string $table, array $payload, string $token): array
    {
        $response = $this->request($token)->post(rtrim(config('supabase.url'), '/').'/rest/v1/'.$table, $payload);
        if ($response->failed()) throw new RuntimeException($response->json('message') ?? 'Could not save '.$table.'.');
        return $response->json() ?? [];
    }
    public function update(string $table, array $query, array $payload, string $token): array
    {
        $response = $this->request($token)->withOptions(['query' => $query])->patch(rtrim(config('supabase.url'), '/').'/rest/v1/'.$table, $payload);
        if ($response->failed()) throw new RuntimeException($response->json('message') ?? 'Could not update '.$table.'.');
        return $response->json() ?? [];
    }

    public function adminRpc(string $function, array $payload = []): array
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $function)) throw new RuntimeException('Invalid database function name.');
        $response = $this->request(null, true)->post(rtrim(config('supabase.url'), '/').'/rest/v1/rpc/'.$function, $payload);
        if ($response->failed()) throw new RuntimeException($response->json('message') ?? 'Database operation failed.');
        $body = $response->json();
        return is_array($body) ? $body : ['result'=>$body];
    }

    public function adminSelect(string $table, array $query = []): array
    {
        $response = $this->request(null, true)->get(rtrim(config('supabase.url'), '/').'/rest/v1/'.$table, $query);
        if ($response->failed()) throw new RuntimeException($response->json('message') ?? 'Could not load '.$table.'.');
        return $response->json() ?? [];
    }
    public function adminUpdate(string $table, array $query, array $payload): array
    {
        $response = $this->request(null, true)->withOptions(['query' => $query])->patch(rtrim(config('supabase.url'), '/').'/rest/v1/'.$table, $payload);
        if ($response->failed()) throw new RuntimeException($response->json('message') ?? 'Could not update '.$table.'.');
        return $response->json() ?? [];
    }

    public function adminDelete(string $table, array $query): array
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) throw new RuntimeException('Invalid table name.');
        $response = $this->request(null, true)->withOptions(['query'=>$query])->delete(rtrim(config('supabase.url'), '/').'/rest/v1/'.$table);
        if ($response->failed()) throw new RuntimeException($response->json('message') ?? 'Could not delete '.$table.'.');
        return $response->json() ?? [];
    }

    public function adminInsert(string $table, array $payload): array
    {
        $response = $this->request(null, true)->post(rtrim(config('supabase.url'), '/').'/rest/v1/'.$table, $payload);
        if ($response->failed()) throw new RuntimeException($response->json('message') ?? 'Could not save '.$table.'.');
        return $response->json() ?? [];
    }
}
