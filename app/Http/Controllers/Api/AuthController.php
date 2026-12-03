<?php

namespace App\Http\Controllers\Api;

use App\Models\RiderActivityLog;
use App\Models\RiderLocationLog;
use Illuminate\Support\Facades\Schema;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Rider Login
     * POST /api/login
     */
    public function login(Request $request)
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if ($user->role !== 'rider') {
            return response()->json([
                'success' => false,
                'message' => 'Only riders can login via this API.',
            ], 403);
        }

        // Check if rider profile exists and optionally active
        $rider = $user->rider;
        if (!$rider) {
            return response()->json([
                'success' => false,
                'message' => 'Rider profile not found.',
            ], 404);
        }

        // Revoke previous tokens (optional - single device)
        // $user->tokens()->delete();

        $token = $user->createToken('rider-app')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login successful',
            'data' => [
                'user' => [
                    'id'    => $user->id,
                    'name'  => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role'  => $user->role,
                ],
                'rider' => [
                    'id'             => $rider->id,
                    'vehicle_type'   => $rider->vehicle_type,
                    'vehicle_number' => $rider->vehicle_number,
                    'status'         => $rider->status,
                ],
                'token' => $token,
            ],
        ]);
    }

    /**
     * Get current authenticated rider profile
     * GET /api/me
     */
    public function me(Request $request)
    {
        $user = $request->user();
        $rider = $user->rider;

        return response()->json([
            'success' => true,
            'data' => [
                'user' => [
                    'id'    => $user->id,
                    'name'  => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role'  => $user->role,
                ],
                'rider' => $rider ? [
                    'id'             => $rider->id,
                    'vehicle_type'   => $rider->vehicle_type,
                    'vehicle_number' => $rider->vehicle_number,
                    'status'         => $rider->status,
                    'last_lat'       => $rider->last_lat,
                    'last_lng'       => $rider->last_lng,
                ] : null,
            ],
        ]);
    }

    /**
     * Logout - revoke current token
     * POST /api/logout
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully',
        ]);
    }

    /**
     * Update rider availability status
     * POST /api/rider/status
     */
    public function updateStatus(Request $request)
    {
        $request->validate([
            'status' => 'required|in:active,inactive',
        ]);

        $rider = $request->user()->rider;

        if (!$rider) {
            return response()->json([
                'success' => false,
                'message' => 'Rider profile not found.',
            ], 404);
        }

        $newStatus = $request->status;
        $now = now();
        $data = [
            'status' => $newStatus,
            'status_changed_at' => $now,
            'last_active_at' => $now,
        ];
        if ($newStatus === 'active') {
            $data['duty_started_at'] = $now;
        }
        $rider->update($data);

        if (\Illuminate\Support\Facades\Schema::hasTable('rider_status_logs')) {
            \App\Models\RiderStatusLog::create([
                'rider_id' => $rider->id,
                'status' => $newStatus,
                'changed_at' => $now,
            ]);
        }

        RiderActivityLog::record(
            $rider->id,
            'status_' . $newStatus,
            'Rider went ' . $newStatus,
            $newStatus === 'active'
                ? 'Duty started at ' . optional($rider->duty_started_at)->toDateTimeString()
                : 'Went inactive at ' . $now->toDateTimeString(),
            null,
            $request->user()->id
        );

        return response()->json([
            'success' => true,
            'message' => 'Status updated to ' . $newStatus,
            'data' => [
                'status' => $rider->status,
                'duty_started_at' => optional($rider->duty_started_at)->toIso8601String(),
                'status_changed_at' => optional($rider->status_changed_at)->toIso8601String(),
            ],
        ]);
    }

    /**
     * Update last known location (optional, basic)
     * POST /api/rider/location
     */
    public function updateLocation(Request $request)
    {
        $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);

        $rider = $request->user()->rider;

        if (!$rider) {
            return response()->json([
                'success' => false,
                'message' => 'Rider profile not found.',
            ], 404);
        }

        $lat = round((float) $request->lat, 8);
        $lng = round((float) $request->lng, 8);
        $source = $request->input('source', 'app');

        $rider->update([
            'last_lat' => $lat,
            'last_lng' => $lng,
            'location_updated_at' => now(),
            'last_active_at' => now(),
        ]);

        if (Schema::hasTable('rider_location_logs')) {
            // throttle: only log if moved or last log > 60s
            $last = RiderLocationLog::where('rider_id', $rider->id)->latest('logged_at')->first();
            $shouldLog = true;
            if ($last && $last->logged_at && $last->logged_at->gt(now()->subSeconds(60))) {
                $dLat = abs((float) $last->lat - $lat);
                $dLng = abs((float) $last->lng - $lng);
                if ($dLat < 0.00015 && $dLng < 0.00015) { // ~15m
                    $shouldLog = false;
                }
            }
            if ($shouldLog) {
                RiderLocationLog::create([
                    'rider_id' => $rider->id,
                    'lat' => $lat,
                    'lng' => $lng,
                    'source' => $source,
                    'logged_at' => now(),
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Location updated',
            'data' => [
                'lat' => $lat,
                'lng' => $lng,
                'location_updated_at' => optional($rider->fresh()->location_updated_at)->toIso8601String(),
            ],
        ]);
    }
}
