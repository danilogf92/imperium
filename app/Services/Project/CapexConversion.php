<?php

namespace App\Services\Project;

use App\Models\Project;
use App\Support\Data\DataTableDefinition;
use Illuminate\Support\Facades\DB;

final class CapexConversion
{
    // A pair supplied in both currencies must not be overwritten by a rate edit.
    public static function completeImport(array &$record, float $rate): void
    {
        $record['currency_sources'] = [];
        foreach (DataTableDefinition::DOLLAR_TO_EURO_COLUMNS as $usd => $eur) {
            if ($record[$usd] != 0 && $record[$eur] != 0) {
                $record['currency_sources'][$usd] = 'both';
            } elseif ($record[$eur] != 0) {
                $record['currency_sources'][$usd] = 'EUR';
                $record[$usd] = round($record[$eur] * $rate, 2);
            } else {
                $record['currency_sources'][$usd] = 'USD';
                $record[$eur] = round($record[$usd] / $rate, 2);
            }
        }
    }

    public static function changeRate(int $year, float $rate): void
    {
        DB::transaction(function () use ($year, $rate) {
            DB::table('capex_rates')->where('year', $year)->lockForUpdate()->firstOrFail();
            DB::table('capex_rates')->where('year', $year)->update(['rate' => $rate]);

            foreach (Project::where('project_order_year', $year)->lockForUpdate()->lazyById(100) as $project) {
                foreach ($project->data()->lockForUpdate()->lazyById(250) as $row) {
                    $sources = $row->currency_sources ?? [];
                    $changes = [];
                    foreach (DataTableDefinition::DOLLAR_TO_EURO_COLUMNS as $usd => $eur) {
                        $dollars = (float) $row->$usd;
                        $euros = (float) $row->$eur;
                        if (! $dollars && ! $euros) {
                            continue;
                        }

                        $source = $sources[$usd] ??= self::legacySource(
                            (float) $project->rate, $dollars, $euros
                        );
                        if ($source === 'EUR') {
                            $changes[$usd] = round($euros * $rate, 2);
                        } elseif ($source === 'USD') {
                            $changes[$eur] = round($dollars / $rate, 2);
                        }
                    }
                    if ($sources !== ($row->currency_sources ?? [])) {
                        $changes['currency_sources'] = json_encode($sources, JSON_THROW_ON_ERROR);
                    }
                    // Derived changes must not reset manual edit timestamps.
                    if ($changes) {
                        DB::table('data')->where('id', $row->id)->update($changes);
                    }
                }
                $project->update(['rate' => $rate]);
            }
        });
    }

    private static function legacySource(float $rate, float $usd, float $eur): string
    {
        if (! $usd || ! $eur) {
            return $usd ? 'USD' : 'EUR';
        }

        // Historical CAPEX amounts are in euros. Preserve independent manual pairs.
        return round($eur * $rate, 2) === $usd ? 'EUR' : 'both';
    }
}
