<?php

namespace App\Services;

use App\Models\Hospital;
use Illuminate\Support\Facades\DB;

class HospitalDeletion
{
    public function delete(Hospital $hospital): void
    {
        DB::transaction(function () use ($hospital) {
            $hospital = Hospital::lockForUpdate()->findOrFail($hospital->id);
            $hospital->is_active = false;
            $hospital->access_is_active = false;
            $hospital->save();
            // Retain operational references for historical reports, but revoke access.
            $hospital->users()->update(['is_active' => false]);
            $hospital->delete();
        });
    }
}
