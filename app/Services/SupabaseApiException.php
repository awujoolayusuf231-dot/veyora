<?php

namespace App\Services;

use RuntimeException;
use Throwable;

class SupabaseApiException extends RuntimeException
{
    public function __construct(
        public readonly string $operation,
        public readonly string $resource,
        public readonly ?int $httpStatus,
        public readonly ?string $supabaseCode,
        public readonly string $diagnosticMessage,
        ?Throwable $previous = null
    ) {
        $context = array_filter([
            $httpStatus === null ? null : 'HTTP '.$httpStatus,
            $supabaseCode ? 'code '.$supabaseCode : null,
        ]);
        $suffix = $context ? ' ('.implode(', ', $context).')' : '';

        parent::__construct('Supabase '.$operation.' failed for '.$resource.$suffix.'.', 0, $previous);
    }

    public function isMissingTable(string $table): bool
    {
        if ($this->resource !== $table) {
            return false;
        }

        if (in_array($this->supabaseCode, ['PGRST205', '42P01'], true)) {
            return true;
        }

        $message = strtolower($this->diagnosticMessage);

        return str_contains($message, "could not find the table 'public.".$table."' in the schema cache")
            || str_contains($message, 'relation "'.$table.'" does not exist');
    }

    public function isMissingColumn(string $table): bool
    {
        return $this->resource === $table
            && in_array($this->supabaseCode, ['PGRST204', '42703'], true);
    }
}
