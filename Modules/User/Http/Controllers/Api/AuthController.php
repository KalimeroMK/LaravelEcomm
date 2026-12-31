<?php

declare(strict_types=1);

namespace Modules\User\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Modules\Core\Helpers\Helper;
use Modules\Core\Http\Controllers\Api\CoreController;
use Modules\User\Actions\LoginUserAction;
use Modules\User\Actions\RegisterUserAction;
use Modules\User\DTOs\UserDTO;
use Modules\User\Http\Requests\Store;
use Modules\User\Http\Resources\UserResource;
use Modules\User\Repository\UserRepository;
use ReflectionException;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends CoreController
{
    public function __construct(
        public readonly UserRepository $repository,
        private readonly LoginUserAction $loginAction,
        private readonly RegisterUserAction $registerAction
    ) {
        // Optional: place auth middleware here if needed
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
            'one_time_password' => ['nullable', 'string'],
        ]);

        $result = $this->loginAction->execute(
            $credentials['email'],
            $credentials['password'],
            $credentials['one_time_password'] ?? null
        );

        if (isset($result['two_factor_required'])) {
            return $this->sendError('Two factor authentication required.', ['error' => 'two_factor_required'], Response::HTTP_UNAUTHORIZED);
        }

        if ($result) {
            return $this->sendResponse($result, 'User signed in');
        }

        return $this->sendError('Unauthorised.', ['error' => 'Unauthorised'], Response::HTTP_UNAUTHORIZED);
    }

    /**
     * @throws ReflectionException
     */
    public function register(Store $request): JsonResponse
    {
        $user = $this->registerAction->execute(UserDTO::fromRequest($request));

        return $this
            ->setMessage(__('apiResponse.storeSuccess', [
                'resource' => Helper::getResourceName($this->repository->modelClass),
            ]))
            ->respond([
                'user' => new UserResource($user),
                'token' => $user->createToken('MyAuthApp')->plainTextToken,
            ]);
    }

    public function socialLogin(string $social): RedirectResponse
    {
        // A provider without credentials 500s inside Socialite; fail soft.
        if (! config("services.{$social}.client_id")) {
            return redirect()->route('login')
                ->with('error', ucfirst($social).' login is not configured.');
        }

        return Socialite::driver($social)->redirect();
    }

    public function handleProviderCallback(string $social): RedirectResponse|JsonResponse
    {
        $userSocial = Socialite::driver($social)->user();

        $user = $this->repository->findByEmail($userSocial->getEmail());

        if ($user instanceof \Modules\User\Models\User) {
            Auth::login($user);

            return redirect()->route('admin');
        }

        return response()->json([
            'name' => $userSocial->getName(),
            'email' => $userSocial->getEmail(),
            'message' => 'User not found. Please register.',
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->tokens()?->delete();

        return response()->json(['message' => 'Logged out successfully']);
    }
}
