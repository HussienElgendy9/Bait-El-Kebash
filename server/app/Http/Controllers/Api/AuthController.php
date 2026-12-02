<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rules;
use Illuminate\Support\Facades\Auth;
use App\Models\LegalDocument;
// use App\Models\PhoneVerification;
use App\Http\Resources\UserResource;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'phone_number'=> ['required','unique:users,phone_number','regex:/^01[0125][0-9]{8}$/'],
            'address' => ['required','string','max:1000'],

            'accept_terms' => ['required', 'accepted'],
            'accept_cancellation_policy' => ['required', 'accepted'],
            'terms_version' => ['required', 'integer', 'min:1'],
            'cancellation_policy_version' => ['required', 'integer', 'min:1'],


        ]);

       $termsVersion = LegalDocument::where('slug', 'terms')
            ->firstOrFail()
            ->versions()
            ->whereNotNull('published_at')
            ->orderByDesc('version')
            ->firstOrFail();

        $cancellationVersion = LegalDocument::where('slug', 'cancellation-refunds')
            ->firstOrFail()
            ->versions()
            ->whereNotNull('published_at')
            ->orderByDesc('version')
            ->firstOrFail();

            if ((int) $request->terms_version !== $termsVersion->version
                || (int) $request->cancellation_policy_version !== $cancellationVersion->version) {
                return response()->json([
                    'message' => 'The policies have changed. Please review and accept the latest versions.',
                ], 409);
            }
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'phone_number'=>$request->phone_number,
            'address'=>$request->address,
            'role'=>'customer',
            'terms_accepted_version_id' => $termsVersion->id,
            'terms_accepted_at' => now(),
            'cancellation_policy_accepted_version_id' => $cancellationVersion->id,
            'cancellation_policy_accepted_at' => now(),
        ]);

        Auth::login($user);
        $request->session()->regenerate();
        // $token = $user->createToken('api-token')->plainTextToken;

        return response()->json([
            'message' => 'Registration successful.',
            'user' => new UserResource($user),
            // 'user' => $user,
            // 'token' => $token,
        ], 201);
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if (! Auth::attempt($validated)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $request->session()->regenerate();

        return response()->json([
            'message' => 'Login successful.',
            'user' => new UserResource($request->user()),
        ]);

        // $user = User::where('email', $validated['email'])->first();

        // if (!$user || !Hash::check($validated['password'], $user->password)) {
        //     throw ValidationException::withMessages([
        //         'email' => ['The provided credentials are incorrect.'],
        //     ]);
        // }

        // $token = $user->createToken('api-token')->plainTextToken;

        // return response()->json([
        //     'message' => 'Login successful.',
        //     'user' => new UserResource($user),
        //     // 'user' => $user,
        //     'token' => $token,
        // ]);
    }

    public function user(Request $request)
    {
        return new UserResource($request->user());

        // return response()->json([
        //     'user' => $request->user(),
        // ]);
    }
    public function update(Request $request)
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone_number' => ['sometimes', 'required', 'regex:/^01[0125][0-9]{8}$/', 'unique:users,phone_number,'.$request->user()->id],
            'address' => ['sometimes', 'required', 'string', 'max:1000'],
        ]);

        $user = $request->user();

        $user->update($validated);

        return response()->json([
            'message' => 'Profile updated successfully.',
            'user' => new UserResource($user),
            // 'user' => $user,
        ]);
    }
        public function logout(Request $request)
    {

    Auth::guard('web')->logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return response()->json(['message' => 'Logged out successfully.']);

        // $request->user()->currentAccessToken()->delete();

        // return response()->json([
        //     'message' => 'Logged out successfully.',
        // ]);
    }
    // public function requestPhoneChange(Request $request)
    // {
    //     $validated = $request->validate([
    //         'phone_number' => [
    //             'required',
    //             'regex:/^01[0125][0-9]{8}$/',
    //             'unique:users,phone_number',
    //         ],
    //     ]);

    //     //invalidate previous active OTPs
    //     PhoneVerification::where('user_id',$request->user()->id)
    //     ->whereNull('invalidated_at')
    //     ->update([
    //         'invalidated_at'=>now(),
    //     ]);

    //     $code = (string) random_int(100000, 999999);

    //     $verification = PhoneVerification::create([
    //         'user_id' => $request->user()->id,
    //         'phone_number' => $validated['phone_number'],
    //         'code' => $code,
    //         'expires_at' => now()->addMinutes(10),
    //     ]);

    //     return response()->json([
    //         'message' => 'Verification code sent successfully.',
    //         'verification_id' => $verification->id,
    //         'code' => $code,
    //     ]);
    // }

    // public function verifyPhoneChange(Request $request)
    // {
    //     $validated = $request->validate([
    //         'verification_id' => ['required', 'integer', 'exists:phone_verifications,id'],
    //         'code' => ['required', 'string', 'size:6'],
    //     ]);

    //     $verification = PhoneVerification::where('id', $validated['verification_id'])
    //         ->where('user_id', $request->user()->id)
    //         ->whereNull('verified_at')
    //         ->whereNull('invalidated_at')
    //         ->first();

    //     if (!$verification) {
    //         return response()->json([
    //             'message' => 'Invalid verification request.',
    //         ], 422);
    //     }

    //     if ($verification->expires_at->isPast()) {
    //         return response()->json([
    //             'message' => 'Verification code has expired.',
    //         ], 422);
    //     }

    //     if ($verification->attempts >= 5) {
    //         $verification->update([
    //             'invalidated_at' => now(),
    //         ]);

    //         return response()->json([
    //             'message' => 'Too many attempts. Please request a new code.',
    //         ], 429);
    //     }

    //     if ($verification->code !== $validated['code']) {
    //         $verification->increment('attempts');

    //         if ($verification->attempts >= 5) {
    //             $verification->update([
    //                 'invalidated_at' => now(),
    //             ]);

    //             return response()->json([
    //                 'message' => 'Too many attempts. Please request a new code.',
    //             ], 429);
    //         }


    //         return response()->json([
    //             'message' => 'Invalid verification code.',
    //         ], 422);
    //     }

    //     $user = $request->user();

    //     $user->update([
    //         'phone_number' => $verification->phone_number,
    //     ]);

    //     $verification->update([
    //         'verified_at' => now(),
    //     ]);

    //     return response()->json([
    //         'message' => 'Phone number verified and updated successfully.',
    //         'user' => new UserResource($user),
    //         // 'user' => $user,
    //     ]);
    // }


}
