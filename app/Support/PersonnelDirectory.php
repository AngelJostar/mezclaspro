<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class PersonnelDirectory
{
    /** The same people and central assignment are used by Personal and Usuarios. */
    public static function query(?int $laboratoryId = null): Builder
    {
        return User::query()
            ->whereDoesntHave('roles', fn (Builder $roles) => $roles->whereIn('name', ['Cliente', 'Institucion']))
            ->when($laboratoryId, fn (Builder $query) => $query->where(function (Builder $query) use ($laboratoryId) {
                $query->whereHas('personnelProfile', fn (Builder $profile) => $profile->where('laboratory_id', $laboratoryId))
                    ->orWhere(fn (Builder $fallback) => $fallback
                        ->whereDoesntHave('personnelProfile', fn (Builder $profile) => $profile->whereNotNull('laboratory_id'))
                        ->whereHas('hospital', fn (Builder $hospital) => $hospital->where('laboratory_id', $laboratoryId)));
            }));
    }
}
