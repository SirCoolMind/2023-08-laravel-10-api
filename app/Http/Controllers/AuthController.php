<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginUserRequest;
use App\Http\Requests\RegisterUserRequest;
use App\Http\Resources\UserDataResource;
use App\Models\User;
use App\Traits\HttpResponses;
use Illuminate\Http\Request;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use League\OAuth2\Server\Exception\OAuthServerException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class AuthController extends Controller
{
    use HttpResponses;

    /**
     * Log in with the Passport password grant.
     * The grant is issued in-process so the SPA does not need the client secret or a second request.
     */
    public function login(
        LoginUserRequest $request,
        ServerRequestInterface $serverRequest,
        ResponseInterface $serverResponse,
        AccessTokenController $tokenController,
    ) {
        $passportRequest = $serverRequest->withParsedBody([
            'scope'         => '*',
            'grant_type'    => 'password',
            'username'      => $request->input('email'),
            'password'      => $request->input('password'),
            'client_id'     => config('auth.passport_password_client_id'),
            'client_secret' => config('auth.passport_password_client_secret'),
        ]);

        try {
            $tokenResponse = $tokenController->issueToken($passportRequest, $serverResponse);
        } catch (OAuthServerException|\Laravel\Passport\Exceptions\OAuthServerException) {
            return $this->invalidCredentials();
        } catch (\Throwable $e) {
            report($e);

            return $this->error('Server error', __('Unable to process the login request. Please try again later.'), 500);
        }

        $tokenData = json_decode($tokenResponse->getContent(), true);

        if ($tokenResponse->getStatusCode() !== 200 || empty($tokenData['access_token'])) {
            return $this->invalidCredentials();
        }

        $user = User::where('email', $request->input('email'))->first();

        if (!$user) {
            return $this->invalidCredentials();
        }

        return $this->authenticated($user, $tokenData['access_token'], $tokenData['refresh_token'] ?? null);
    }

    /**
     * Not routed (registration is closed); kept for when sign-up is opened again.
     */
    public function register(RegisterUserRequest $request)
    {
        $user = User::create($request->validated());

        return $this->authenticated($user, $user->createToken('appToken')->accessToken);
    }

    public function logout(Request $request)
    {
        $request->user()?->token()?->revoke();

        return $this->success([
            'message' => 'You have successfully been logged out.',
        ]);
    }

    private function authenticated(User $user, string $token, ?string $refreshToken = null)
    {
        return $this->success([
            'user_data'     => new UserDataResource($user),
            'user_email'    => $user->email,
            'user_name'     => $user->name,
            'token'         => $token,
            'refresh_token' => $refreshToken,
        ]);
    }

    private function invalidCredentials()
    {
        return $this->error('Invalid credentials', __('The provided email or password is incorrect'), 401);
    }
}
