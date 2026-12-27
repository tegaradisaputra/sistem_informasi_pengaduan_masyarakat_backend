<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreComplaintRequest;
use App\Models\Category;
use App\Models\Complaint;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ComplaintController extends Controller
{
    public function categories(): JsonResponse
    {
        return response()->json([
            'data' => Category::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function store(StoreComplaintRequest $request): JsonResponse
    {
        $data = $request->validated();

        $currentUser = auth('api')->user();

        $complaint = DB::transaction(function () use ($currentUser, $data): Complaint {
            $initialStatus = 'submitted';

            $complaint = $currentUser->complaints()->create([
                'reference_no' => 'LPRIN-'.Str::upper((string) Str::ulid()),
                'category_id' => $data['category_id'],
                'title' => $data['title'],
                'description' => $data['description'],
                'location_text' => $data['location_text'],
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'status' => $initialStatus,
                'submitted_at' => now(),
            ]);

            $complaint->statusHistories()->create([
                'actor_id' => $currentUser->id,
                'from_status' => null,
                'to_status' => $initialStatus,
                'note' => 'Pengaduan dibuat.',
                'is_public' => true,
            ]);

            return $complaint;
        });

        return response()->json([
            'message' => 'Pengaduan berhasil dibuat.',
            'data' => [
                'id' => $complaint->id,
                'reference_no' => $complaint->reference_no,
                'category_id' => $complaint->category_id,
                'title' => $complaint->title,
                'description' => $complaint->description,
                'location_text' => $complaint->location_text,
                'latitude' => $complaint->latitude,
                'longitude' => $complaint->longitude,
                'status' => $complaint->status,
                'submitted_at' => $complaint->submitted_at,
            ],
        ], 201);
    }
}
