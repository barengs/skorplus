<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\TopCampus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class AdminTopCampusController extends Controller
{
    /**
     * Public/student list of active top campuses.
     */
    public function publicList(): JsonResponse
    {
        return response()->json(TopCampus::getActiveOrDefaults()->values());
    }

    /**
     * Admin list of all top campuses.
     */
    public function index(Request $request): JsonResponse
    {
        $query = TopCampus::ordered();

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('abbreviation', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhere('favorite_majors', 'like', "%{$search}%");
            });
        }

        return response()->json($query->get());
    }

    /**
     * Store a new top campus entry.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'abbreviation' => 'nullable|string|max:30',
            'location' => 'nullable|string|max:150',
            'national_rank' => 'nullable|integer|min:1',
            'world_rank' => 'nullable|string|max:60',
            'accreditation' => 'nullable|string|max:50',
            'min_utbk_score' => 'nullable|integer|min:100|max:1000',
            'favorite_majors' => 'nullable|string|max:500',
            'highlight' => 'nullable|string|max:1000',
            'website_url' => 'nullable|url|max:255',
            'source' => 'nullable|string|max:100',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $maxOrder = (int) TopCampus::max('sort_order');

        $campus = TopCampus::create([
            'name' => trim($validated['name']),
            'abbreviation' => $validated['abbreviation'] ?? null,
            'location' => $validated['location'] ?? null,
            'national_rank' => $validated['national_rank'] ?? ($maxOrder + 1),
            'world_rank' => $validated['world_rank'] ?? null,
            'accreditation' => $validated['accreditation'] ?? 'Unggul',
            'min_utbk_score' => $validated['min_utbk_score'] ?? null,
            'favorite_majors' => $validated['favorite_majors'] ?? null,
            'highlight' => $validated['highlight'] ?? null,
            'website_url' => $validated['website_url'] ?? null,
            'source' => $validated['source'] ?? 'Admin SkorPluss',
            'is_active' => $validated['is_active'] ?? true,
            'sort_order' => $validated['sort_order'] ?? ($maxOrder + 1),
        ]);

        AuditLog::record(
            'CREATE_TOP_CAMPUS',
            "Menambahkan info kampus terbaik '{$campus->name}'.",
            'system',
            $campus
        );

        return response()->json([
            'message' => 'Info kampus terbaik berhasil ditambahkan.',
            'campus' => $campus,
        ], 201);
    }

    /**
     * Update an existing top campus entry.
     */
    public function update(Request $request, TopCampus $topCampus): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:150',
            'abbreviation' => 'nullable|string|max:30',
            'location' => 'nullable|string|max:150',
            'national_rank' => 'nullable|integer|min:1',
            'world_rank' => 'nullable|string|max:60',
            'accreditation' => 'nullable|string|max:50',
            'min_utbk_score' => 'nullable|integer|min:100|max:1000',
            'favorite_majors' => 'nullable|string|max:500',
            'highlight' => 'nullable|string|max:1000',
            'website_url' => 'nullable|url|max:255',
            'source' => 'nullable|string|max:100',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $topCampus->update([
            'name' => isset($validated['name']) ? trim($validated['name']) : $topCampus->name,
            'abbreviation' => array_key_exists('abbreviation', $validated) ? $validated['abbreviation'] : $topCampus->abbreviation,
            'location' => array_key_exists('location', $validated) ? $validated['location'] : $topCampus->location,
            'national_rank' => array_key_exists('national_rank', $validated) ? (int) $validated['national_rank'] : $topCampus->national_rank,
            'world_rank' => array_key_exists('world_rank', $validated) ? $validated['world_rank'] : $topCampus->world_rank,
            'accreditation' => array_key_exists('accreditation', $validated) ? ($validated['accreditation'] ?: 'Unggul') : $topCampus->accreditation,
            'min_utbk_score' => array_key_exists('min_utbk_score', $validated) ? $validated['min_utbk_score'] : $topCampus->min_utbk_score,
            'favorite_majors' => array_key_exists('favorite_majors', $validated) ? $validated['favorite_majors'] : $topCampus->favorite_majors,
            'highlight' => array_key_exists('highlight', $validated) ? $validated['highlight'] : $topCampus->highlight,
            'website_url' => array_key_exists('website_url', $validated) ? $validated['website_url'] : $topCampus->website_url,
            'source' => array_key_exists('source', $validated) ? ($validated['source'] ?: 'Admin SkorPluss') : $topCampus->source,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $topCampus->is_active,
            'sort_order' => array_key_exists('sort_order', $validated) ? (int) $validated['sort_order'] : $topCampus->sort_order,
        ]);

        AuditLog::record(
            'UPDATE_TOP_CAMPUS',
            "Memperbarui info kampus terbaik '{$topCampus->name}'.",
            'system',
            $topCampus
        );

        return response()->json([
            'message' => 'Info kampus terbaik berhasil diperbarui.',
            'campus' => $topCampus->fresh(),
        ]);
    }

    /**
     * Delete a top campus entry.
     */
    public function destroy(TopCampus $topCampus): JsonResponse
    {
        $name = $topCampus->name;
        $topCampus->delete();

        AuditLog::record(
            'DELETE_TOP_CAMPUS',
            "Menghapus info kampus terbaik '{$name}'.",
            'system'
        );

        return response()->json([
            'message' => 'Info kampus terbaik berhasil dihapus.',
        ]);
    }

    /**
     * Grab / sync top Indonesian university data from external source (Hipolabs API)
     * enriched with curated QS WUR & SNPMB dataset, falling back cleanly if offline.
     */
    public function syncFromSource(): JsonResponse
    {
        $externalByName = collect();
        $usedExternalSource = false;

        try {
            $response = Http::timeout(4)
                ->acceptJson()
                ->get('http://universities.hipolabs.com/search', ['country' => 'Indonesia']);

            if ($response->successful() && is_array($response->json())) {
                $externalByName = collect($response->json())
                    ->filter(fn ($item) => is_array($item) && ! empty($item['name']))
                    ->keyBy(fn ($item) => strtolower(trim((string) $item['name'])));
                $usedExternalSource = $externalByName->isNotEmpty();
            }
        } catch (\Throwable) {
            // Fallback cleanly to curated dataset when network/external API is unavailable
        }

        $curated = TopCampus::defaultTopCampuses();
        $synced = [];

        foreach ($curated as $entry) {
            $lookupKey = strtolower(trim($entry['name']));
            $externalMatch = $externalByName->get($lookupKey);

            // Handle naming variations such as "Bogor Agricultural University (IPB)"
            if (! $externalMatch && $entry['abbreviation'] === 'IPB') {
                $externalMatch = $externalByName->first(
                    fn ($item) => str_contains(strtolower((string) ($item['name'] ?? '')), 'bogor agricultural')
                        || str_contains(strtolower((string) ($item['name'] ?? '')), 'ipb')
                );
            }

            $websiteUrl = $entry['website_url'];
            $sourceLabel = $entry['source'];

            if ($externalMatch && ! empty($externalMatch['web_pages'][0])) {
                $websiteUrl = (string) $externalMatch['web_pages'][0];
                $sourceLabel = 'Hipolabs API + QS WUR';
            }

            $campus = TopCampus::updateOrCreate(
                ['name' => $entry['name']],
                [
                    'abbreviation' => $entry['abbreviation'],
                    'location' => $entry['location'],
                    'national_rank' => $entry['national_rank'],
                    'world_rank' => $entry['world_rank'],
                    'accreditation' => $entry['accreditation'],
                    'min_utbk_score' => $entry['min_utbk_score'],
                    'favorite_majors' => $entry['favorite_majors'],
                    'highlight' => $entry['highlight'],
                    'website_url' => $websiteUrl,
                    'source' => $sourceLabel,
                    'is_active' => true,
                    'sort_order' => $entry['sort_order'],
                ]
            );

            $synced[] = $campus;
        }

        AuditLog::record(
            'SYNC_TOP_CAMPUSES',
            'Melakukan sinkronisasi data kampus terbaik ('.count($synced).' kampus).',
            'system'
        );

        return response()->json([
            'message' => $usedExternalSource
                ? 'Berhasil grab & sinkron '.count($synced).' data kampus terbaik dari Hipolabs API & QS WUR.'
                : 'Berhasil sinkron '.count($synced).' data kampus terbaik dari referensi QS WUR & SNPMB.',
            'external_fetched' => $usedExternalSource,
            'count' => count($synced),
            'campuses' => TopCampus::ordered()->get(),
        ]);
    }
}
