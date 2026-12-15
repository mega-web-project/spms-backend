<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Mail\ResetLinkMail;
use App\Models\User;
use App\Support\CredentialCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use function Illuminate\Support\defer;
use App\Events\RequestCreated;

class AuthController extends Controller
{
    // Register user
    public function register(Request $request)
    {
        // Validate the request data
        $validatedData = $request->validate([
            'full_name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'role' => ['required', 'string', Rule::in(User::ROLES)],
            'password' => 'required|string|min:8',
            'status' => ['nullable', 'string', Rule::in(User::STATUSES)],
        ]);

        // Create the user
        $user = User::create([
            'full_name' => $validatedData['full_name'],
            'email' => $validatedData['email'],
            'password' => Hash::make($validatedData['password']),
            'role' => $validatedData['role'],
            'status' => $validatedData['status'] ?? 'active',
            'created_by' => auth()->id(),
        ]);

        // No token here: the new user gets their own by logging in.
        return response()->json([
            'user' => $user,
        ], 201);
    }

    // Login user
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        $user = CredentialCheck::user($credentials['email'], $credentials['password'], $request->ip());

        if (! $user) {
            return response()->json(['message' => 'Invalid email or password'], 401);
        }

        if (! $user->isActive()) {
            return response()->json([
                'message' => 'This account has been deactivated. Please contact an administrator.',
            ], 403);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
        ]);
    }

    // Logout user
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Successfully logged out']);
    }

    // Get authenticated user details
    public function user(Request $request)
    {
        $user = $request->user()->load('roles');

        return response()->json([
            'status' => 'success',
            'data' => $user,
        ]);
    }

    public function forgotPassword(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|string|email',
        ]);

        $frontendUrl = rtrim((string) config('app.frontend_url'), '/');

        if ($frontendUrl === '') {
            Log::error('Password reset is not available: FRONTEND_URL is not set.');

            return response()->json(['message' => 'Password reset is not set up on this server.'], 503);
        }

        // Done after the response, so neither the answer nor how long it takes
        // shows whether the email belongs to an account.
        defer(fn () => Password::sendResetLink(
            ['email' => $validated['email'], 'status' => 'active'],
            function (User $user, string $token) use ($frontendUrl) {
                $query = http_build_query(['token' => $token, 'email' => $user->email]);

                Mail::to($user->email)->send(
                    new ResetLinkMail($user->full_name, "{$frontendUrl}/reset-password?{$query}")
                );
            }
        ));

        return response()->json([
            'message' => 'If that email belongs to an active account, a reset link is on its way.',
        ]);
    }

    public function resetPassword(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|string|email',
            'token' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $status = Password::reset(
            $validated + ['status' => 'active'],
            function (User $user, string $password) {
                $user->update(['password' => Hash::make($password)]);

                // Whoever was signed in with the old password has to sign in again
                $user->tokens()->delete();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json([
                'message' => 'This reset link is invalid or has expired. Please request a new one.',
            ], 400);
        }

        return response()->json([
            'success' => true,
            'message' => 'Password reset successful. You can now log in.',
        ]);
    }

    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8|confirmed|different:current_password',
        ]);

        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            return response()->json([
                'message' => 'Current password is incorrect',
            ], 400);
        }

        $user->update(['password' => Hash::make($validated['new_password'])]);

        // Sign out everywhere else
        $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();

        return response()->json([
            'message' => 'Password changed successfully',
        ]);
    }

        //function to get all users (for admin)
    public function index()
    {
        //validate if the user is admin
        $user = auth()->user();
        if ($user->role !== 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }
        $users = User::all();
        return response()->json($users);
    }

public function update(Request $request, $id)
{
    // Find user
    $user = User::findOrFail($id);

    // Validate request
    $validated = $request->validate([
        'full_name' => 'required|string|max:255',
        'email' => 'required|email|unique:users,email,' . $user->id,
        'password' => 'sometimes|string|min:8',
        'role' => ['sometimes', 'string', Rule::in(User::ROLES)],
        'status' => ['sometimes', 'string', Rule::in(User::STATUSES)],
    ]);

    $staysActiveAdmin = ($validated['role'] ?? $user->role) === 'admin'
        && ($validated['status'] ?? $user->status) === 'active';

    if (! $staysActiveAdmin && $this->isLastActiveAdmin($user)) {
        return $this->lastAdminResponse();
    }

    // Hash password if provided
    if (!empty($validated['password'])) {
        $validated['password'] = Hash::make($validated['password']);
    } else {
        unset($validated['password']);
    }

    // Update user
    $user->update($validated);

    if (! $user->isActive()) {
        $user->tokens()->delete();
    }

    // 🔥 Broadcasting is NOT optional
    broadcast(new RequestCreated($user))->toOthers();

    return response()->json([
        'message' => 'User updated successfully',
        'user' => $user
    ], 200);
}


    public function activateOrdeactivate($id){
        
        $user = User::find($id);
        if(!$user){
            return response()->json(['message' => 'User not found'], 404);
        }

        if ($this->isLastActiveAdmin($user)) {
            return $this->lastAdminResponse();
        }

        $user->status = $user->isActive() ? 'inactive' : 'active';
        $user->save();

        if (! $user->isActive()) {
            $user->tokens()->delete();
        }

        return response()->json(['message' => 'User status updated successfully']);
    }

    private function isLastActiveAdmin(User $user): bool
    {
        return $user->role === 'admin'
            && $user->isActive()
            && ! User::where('role', 'admin')
                ->where('status', 'active')
                ->whereKeyNot($user->getKey())
                ->exists();
    }

    private function lastAdminResponse()
    {
        return response()->json([
            'message' => 'This is the last active administrator, so it must stay an active administrator.',
        ], 422);
    }
}
