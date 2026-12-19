<?php

namespace App\Http\Controllers;

use App\Models\Monitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MonitorController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        if (Monitor::query()->count() >= 100) {
            return response()->json([
                'message' => 'This StatusDeck instance has reached its limit of 100 monitors.',
            ], 422);
        }

        $monitor = Monitor::query()->create($this->validated($request) + [
            'next_check_at' => now(),
        ]);

        return response()->json($monitor, 201);
    }

    public function update(Request $request, Monitor $monitor): JsonResponse
    {
        $monitor->update($this->validated($request) + [
            'next_check_at' => now(),
        ]);

        return response()->json($monitor->fresh());
    }

    public function destroy(Monitor $monitor): JsonResponse
    {
        $monitor->delete();

        return response()->json(['deleted' => true]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'url' => ['required', 'string', 'url:http,https', 'max:2048'],
            'check_interval' => ['required', 'integer', 'between:10,3600'],
            'timeout' => ['required', 'integer', 'between:1,30'],
            'expected_status' => ['required', 'integer', 'between:100,599'],
        ]);
    }
}
