<?php

namespace App\Services\User;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Saves organizational membership. Access remains governed by the existing plant roles. */
class UserOrganizationService
{
    public function save(User $user, array $data): User
    {
        $validated = Validator::make(['data' => $data], [
            'data.country_id' => ['required', 'integer', 'exists:countries,id'],
            'data.primary_company_id' => ['required', 'integer', 'exists:companies,id'],
            'data.job_title_id' => ['required', 'integer', 'exists:job_titles,id'],
            'data.company_ids' => ['required', 'array', 'min:1'],
            'data.company_ids.*' => ['required', 'integer', 'distinct', 'exists:companies,id'],
        ])->validate()['data'];
        $companyIds = array_map('intval', $validated['company_ids']);
        $primaryId = (int) $validated['primary_company_id'];

        if (! in_array($primaryId, $companyIds, true)) {
            throw ValidationException::withMessages([
                'data.primary_company_id' => 'La planta principal debe estar entre las plantas asociadas.',
            ]);
        }
        if (! Company::query()->whereKey($primaryId)
            ->whereHas('city', fn ($query) => $query->where('country_id', $validated['country_id']))->exists()) {
            throw ValidationException::withMessages([
                'data.primary_company_id' => 'La planta principal debe pertenecer al pais seleccionado.',
            ]);
        }

        return DB::transaction(function () use ($user, $data, $companyIds): User {
            unset($data['company_ids'], $data['roles']);
            $user->fill($data);
            $user->save();
            $user->companies()->sync($companyIds);
            $user->unsetRelation('companies');

            return $user;
        });
    }
}
