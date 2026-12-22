<?php

namespace App\Services;

use App\Models\BlockedLead;
use App\Models\Company;
use App\Support\DigitalIdentity;
use App\Support\Normalize;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;

/**
 * Leads excluidos que nao devem voltar sozinhos (agente, pesquisa, CSV). Reconhece por telefone, CNPJ, Instagram ou
 * nome + cidade. Site nao entra na regra: dominio compartilhado bloquearia empresas distintas.
 */
final class LeadBlocklist
{
    public function __construct(private readonly CurrentWorkspace $current)
    {
    }

    public function add(Company $company): BlockedLead
    {
        return BlockedLead::create([
            'name' => $company->name,
            'city' => $company->city,
            'name_key' => Normalize::text($company->name),
            'city_key' => Normalize::text($company->city) ?: null,
            'phone' => Normalize::phone($company->phone),
            'landline' => Normalize::phone($company->landline),
            'cnpj' => Normalize::cnpj($company->cnpj),
            'instagram' => DigitalIdentity::instagramHandle($company->instagram),
            'created_by' => $this->current->userId(),
        ]);
    }

    /** @param array<string,mixed> $row name, city, phone, landline, cnpj, instagram */
    public function find(array $row): ?BlockedLead
    {
        return $this->matching($row)->first();
    }

    /** Cadastro manual e uma decisao humana: libera o que estava bloqueado. @param array<string,mixed> $row */
    public function release(array $row): int
    {
        return $this->matching($row)->delete();
    }

    /** @param array<string,mixed> $row @return Builder<BlockedLead> */
    private function matching(array $row): Builder
    {
        $phones = array_values(array_unique(array_filter([Normalize::phone($row['phone'] ?? null), Normalize::phone($row['landline'] ?? null)])));
        $cnpj = Normalize::cnpj($row['cnpj'] ?? null);
        $instagram = DigitalIdentity::instagramHandle($row['instagram'] ?? null);
        $name = Normalize::text($row['name'] ?? null);
        $city = Normalize::text($row['city'] ?? null);

        return BlockedLead::query()->where(function (Builder $q) use ($phones, $cnpj, $instagram, $name, $city) {
            $q->whereRaw('1 = 0'); // sem nenhum identificador, nada coincide
            if ($phones !== []) {
                $q->orWhereIn('phone', $phones)->orWhereIn('landline', $phones);
            }
            if ($cnpj !== null) {
                $q->orWhere('cnpj', $cnpj);
            }
            if ($instagram !== null) {
                $q->orWhere('instagram', $instagram);
            }
            if ($name !== '' && $city !== '') {
                $q->orWhere(fn (Builder $w) => $w->where('name_key', $name)->where('city_key', $city));
            }
        });
    }
}
