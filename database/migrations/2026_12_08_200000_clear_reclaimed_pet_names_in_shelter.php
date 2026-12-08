<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $returnedApps = DB::table('adoption_applications')
            ->where('status', 'returned')
            ->orderByDesc('returned_at')
            ->get();

        foreach ($returnedApps as $app) {
            $pet = DB::table('pets')->where('id', $app->pet_id)->first();
            if (! $pet) {
                continue;
            }

            if (in_array($pet->status, ['in_shelter', 'available'], true) && ! empty($pet->name)) {
                $petName = trim((string) $pet->name);
                $existingMsg = (string) ($app->message ?? '');
                if ($petName !== '' && ! preg_match('/^pet\s*(no\.?|#)?\s*\d+$/i', $petName) && ! preg_match('/Proposed Pet Name:/i', $existingMsg)) {
                    DB::table('adoption_applications')
                        ->where('id', $app->id)
                        ->update([
                            'message' => 'Proposed Pet Name: ' . $petName . ($existingMsg !== '' ? ("\n" . $existingMsg) : ''),
                        ]);
                }

                DB::table('pets')
                    ->where('id', $pet->id)
                    ->update(['name' => null]);
            }
        }
    }

    public function down(): void
    {
        // Historical pet names remain preserved on each returned application record.
    }
};
