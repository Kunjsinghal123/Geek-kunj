<?php

namespace App\Http\Controllers;

use App\Mail\SendOtpMail;
use App\Models\OtpVerification;
use App\Models\Store;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AuthController extends Controller
{
    public function showSignIn()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.sign-in');
    }

    public function sendOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $email = strtolower(trim($request->email));
        $key = 'otp_send_' . $email;

        if (cache()->has($key)) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'OTP_RATE_LIMITED',
                    'message' => 'Please wait before requesting another OTP',
                ],
            ], 429);
        }

        $store = Store::where('store_email', $email)->first();

        if (!$store) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'STORE_NOT_FOUND',
                    'message' => 'No connected Shopify store found with this email. Install your store first.',
                ],
            ], 404);
        }

        if (!$store->is_active) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'STORE_INACTIVE',
                    'message' => 'This Shopify store is currently uninstalled. Reconnect your store to sign in.',
                ],
            ], 403);
        }

        $otp = random_int(100000, 999999);

        OtpVerification::updateOrCreate(
            ['store_email' => $email],
            [
                'otp' => Hash::make((string) $otp),
                'expires_at' => Carbon::now()->addMinutes(5),
            ]
        );

        cache()->put($key, true, now()->addSeconds(30));

        try {
            Mail::to($email)->send(new SendOtpMail($otp, $store->store_name ?? $store->store_domain));
        } catch (\Throwable $e) {
            Log::error('Failed to send OTP email', ['email' => $email, 'message' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'MAIL_SEND_FAILED',
                    'message' => 'Unable to send OTP email. Check mail configuration.',
                ],
            ], 500);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'message' => 'OTP sent successfully',
            ],
        ], 200);
    }

    public function verifyOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required|digits:6',
        ]);

        $email = strtolower(trim($request->email));
        $record = OtpVerification::where('store_email', $email)->first();

        if (!$record || !$record->otp || !Hash::check((string) $request->otp, $record->otp)) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'INVALID_OTP',
                    'message' => 'Invalid OTP',
                ],
            ], 400);
        }

        if (!$record->expires_at || $record->isExpired()) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'OTP_EXPIRED',
                    'message' => 'OTP expired',
                ],
            ], 400);
        }

        $record->update([
            'otp' => null,
            'expires_at' => null,
        ]);

        $store = Store::where('store_email', $email)->first();

        if (!$store) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'STORE_NOT_FOUND',
                    'message' => 'Store not found with this email',
                ],
            ], 404);
        }

        Auth::login($store);
        $request->session()->regenerate();

        return response()->json([
            'success' => true,
            'data' => [
                'message' => 'OTP verified successfully',
                'redirect' => route('dashboard'),
            ],
        ], 200);
    }

    public function signOut(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
