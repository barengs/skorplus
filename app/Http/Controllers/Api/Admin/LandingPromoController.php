<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\LandingPromo;
use Illuminate\Http\Request;

class LandingPromoController extends Controller
{
    public function show()
    {
        $promo = LandingPromo::latest()->first();
        if ($promo) {
            $promo->ensureEndsAtInitialized();
        } else {
            $promo = new LandingPromo;
        }

        return response()->json($promo);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'text' => 'required|string|max:255',
            'countdown_seconds' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
            'reset_countdown' => 'nullable|boolean',
        ]);

        $seconds = (int) ($validated['countdown_seconds'] ?? 0);
        $resetRequested = ! empty($validated['reset_countdown']);
        unset($validated['reset_countdown']);
        $validated['countdown_seconds'] = $seconds;

        $promo = LandingPromo::latest()->first();
        if ($promo) {
            if ($seconds <= 0) {
                $validated['ends_at'] = null;
            } elseif (
                $resetRequested
                || (int) $promo->countdown_seconds !== $seconds
                || $promo->ends_at === null
                || $promo->ends_at->isPast()
            ) {
                $validated['ends_at'] = now()->addSeconds($seconds);
            }

            $promo->update($validated);
        } else {
            $validated['ends_at'] = $seconds > 0 ? now()->addSeconds($seconds) : null;
            $promo = LandingPromo::create($validated);
        }

        return response()->json($promo->fresh());
    }
}
