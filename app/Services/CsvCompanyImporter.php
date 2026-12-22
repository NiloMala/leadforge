<?php

namespace App\Services;

use App\Models\Search;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Importa CSV de origem declarada pelo usuario (PRD: "importar CSV de origem legitima").
 * Cabecalho obrigatorio com "name". Limite de linhas em config. Reaproveita a deduplicacao e
 * registra o lote como Search(kind=import) para permitir revisao de duplicidades incertas.
 */
final class CsvCompanyImporter
{
    private const COLUMNS = ['name', 'category', 'segment', 'city', 'state', 'phone', 'email', 'website', 'address', 'neighborhood', 'cnpj'];

    public function __construct(private readonly CompanyIngestor $ingestor, private readonly AuditLogger $audit)
    {
    }

    /** @return array{search_id:int,created:int,merged:int,review:int,invalid:int,errors:list<array{line:int,message:string}>} */
    public function import(UploadedFile $file, ?int $userId): array
    {
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'Nao foi possivel ler o arquivo.']);
        }

        $first = fgets($handle);
        rewind($handle);
        $delimiter = substr_count((string) $first, ';') > substr_count((string) $first, ',') ? ';' : ',';

        $header = fgetcsv($handle, 0, $delimiter);
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header ?: []);
        if (! in_array('name', $header, true)) {
            fclose($handle);
            throw ValidationException::withMessages(['file' => 'O CSV precisa ter a coluna "name" no cabecalho.']);
        }

        $max = (int) config('leadforge.import.max_rows');
        $search = Search::create([
            'user_id' => $userId,
            'kind' => 'import',
            'provider' => 'csv_import',
            'filters' => ['filename' => $file->getClientOriginalName()],
            'status' => 'running',
            'started_at' => now(),
        ]);

        $license = ['name' => 'Lista informada pelo usuario (declarada)', 'ttl_days' => null, 'storable' => true, 'fields_allowed' => ['*']];
        $counts = ['created' => 0, 'merged' => 0, 'review' => 0, 'blocked' => 0, 'invalid' => 0];
        $errors = [];
        $line = 1;
        $processed = 0;

        while (($cells = fgetcsv($handle, 0, $delimiter)) !== false) {
            $line++;
            if ($cells === [null] || $cells === []) {
                continue;
            }
            if (++$processed > $max) {
                fclose($handle);
                $search->update(['status' => 'failed', 'error' => "Limite de $max linhas excedido.", 'finished_at' => now()]);
                throw ValidationException::withMessages(['file' => "O arquivo excede o limite de $max linhas."]);
            }

            $row = [];
            foreach ($header as $i => $column) {
                if (in_array($column, self::COLUMNS, true)) {
                    $row[$column] = $cells[$i] ?? null;
                }
            }
            if (blank($row['name'] ?? null)) {
                $counts['invalid']++;
                $errors[] = ['line' => $line, 'message' => 'Nome da empresa ausente.'];

                continue;
            }

            $result = $this->ingestor->ingestInto($search, $row, 'csv_import', 'declared', $license);
            $counts[$result->outcome]++;
        }
        fclose($handle);

        $search->update([
            'status' => 'succeeded',
            'results_count' => $counts['created'] + $counts['merged'] + $counts['review'],
            'finished_at' => now(),
        ]);
        $this->audit->record('companies.imported', $search, $counts, $userId);

        return ['search_id' => $search->id] + $counts + ['errors' => $errors];
    }
}
