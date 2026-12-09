<?php

namespace App\Http\Controllers;

use Illuminate\Support\Str;
use Illuminate\Http\Request;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Validation\Rules\Password as RulesPassword;
use App\Traits\ApiResponser;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Facades\Image;
use DB;
use Illuminate\Support\Facades\Validator;
use Auth;
use Hash;

class UserController extends Controller
{
    //
    use ApiResponser;

    public function root()
    {
       //root route
    }

    public function login(Request $request){

        try{

            $validator = $this->validateLogin();
            if($validator->fails()){
                return $this->errorResponse($validator->messages(), 422);
            }

            $user = User::where('email',$request->email)->first();
            if(!$user || !Hash::check($request->password,$user->password)){
                return $this->errorResponse("Not a valid user", 404);
            }

            $token = $user->createToken((string)$request->device_name)->plainTextToken;

            $response = [
                "user"=>$user,
                "token"=>$token
            ];

            return $this->successResponse($response,"Login successful", 200);

        }catch(\Exception $e){
            return $this->errorResponse($e->getMessage(), 404);
        }
    }

     //this method adds new users
     public function signup(Request $request)
     {

        try{
           
            $validator = $this->validateRegister();
            if($validator->fails()){
               return $this->errorResponse($validator->messages(), 422);
            }
   
   
            $user = User::create([
                'firstname' => $request->firstname,
                'lastname' => $request->lastname,
                'gender' => $request->gender,
                'role_id' => '1',
                'password' => Hash::make($request->password),
                'email' => $request->email
            ]);
    
            $response = [
               'token' => $user->createToken((string)$request->device_name)->plainTextToken
            ];

            $user->sendEmailVerificationNotification();
   
            //send verification email
        //    $url = env("API_URL", "http://localhost:8001").'/api/email/verification-notification';
        //    Http::withToken($response['token'])->post($url, []);
   
           //dd($response['token']);
   
           return $this->successResponse($response, "Signup successful.Check mail for verification link", 201);
   
            
        }catch(\Exception $e){
            return $this->errorResponse($e->getMessage(), 404);
        }

    }

     // this method signs out users by removing tokens
    public function logout()
    {
        try{

            auth()->user()->tokens()->delete();
            $response = [
                'message' => 'Tokens Revoked'
            ];
            return $this->successResponse($response,"Logout Successful",200);

        }catch(\Exception $e){
            return $this->errorResponse($e->getMessage(), 404);
        }
      
    }

    public function forgotPassword(Request $request)
    {

        $validator = $this->validateForgotPassword();
        if($validator->fails()){
           return $this->errorResponse($validator->messages(), 422);
        }

        $status = Password::sendResetLink(
            $request->only('email')
        );

        if ($status == Password::RESET_LINK_SENT) {
            $response = [
                'status' => __($status)
            ];
            return $this->successResponse($response,"Reset link has been sent", 200);
        }

        return $this->errorResponse(trans($status), 422);
    }

    public function reset(Request $request)
    {
        $validator = $this->validateResetPassword();
        if($validator->fails()){
           return $this->errorResponse($validator->messages(), 422);
        }

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'remember_token' => Str::random(60),
                ])->save();

                $user->tokens()->delete();

                event(new PasswordReset($user));
            }
        );

        if ($status == Password::PASSWORD_RESET) {
            return $this->successResponse(null,"Password reset successfully", 200);
        }

        return $this->errorResponse(__($status),500);

    }

     /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */

    public function getUsers(){
        try{
            $users= User::latest()->get();
            return $this->successResponse($users);
        }catch(\Exception $e){
            return $this->errorResponse($e->getMessage(), 404);
        }
    }


    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */

    public function getUser($id) {

        try{
            if ((int) $id !== (int) Auth::id() && !Auth::user()->isAdmin()) {
                return $this->errorResponse("Unauthorized action", 403);
            }
            $user= User::where('id', $id)->firstOrFail();
            return $this->successResponse($user);
        }catch(\Exception $e){
            return $this->errorResponse($e->getMessage(), 404);
        }
        
    }


     /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function deleteUser($id)
    {
        try{

            $user = User::findOrFail($id);
            if ($guard = $this->guardAdminChange($user, User::ROLE_AUTHOR, 'delete')) {
                return $guard;
            }
            $user->tokens()->delete();
            $user->delete();
            return $this->successResponse(null,"Deleted successfully", 200);

        }catch(\Exception $e){
            return $this->errorResponse( $e->getMessage(), 404);
        }
    }

    /**
     * Admin: create an account. The admin vouches for the address, so it is
     * marked verified; the person can change the password from their account.
     */
    public function createUser(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'firstname' => 'required|string|min:2|max:50',
            'lastname' => 'required|string|min:2|max:50',
            'gender' => 'required|in:male,female',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'role_id' => 'required|integer|in:' . User::ROLE_AUTHOR . ',' . User::ROLE_ADMIN,
            'password' => 'required|string|min:8|max:100',
        ]);
        if ($validator->fails()) {
            return $this->errorResponse($validator->messages(), 422);
        }

        $user = new User();
        $user->forceFill([
            'firstname' => $request->firstname,
            'lastname' => $request->lastname,
            'gender' => $request->gender,
            'email' => $request->email,
            'phone' => $request->phone,
            'role_id' => (int) $request->role_id,
            'password' => Hash::make($request->password),
            'email_verified_at' => now(),
        ])->save();

        return $this->successResponse($user->fresh(), "User created", 201);
    }

    /**
     * Admin: update another user's details and role (and optionally set a new password).
     */
    public function updateUser(Request $request, $id)
    {
        $user = User::find($id);
        if (!$user) {
            return $this->errorResponse("User not found", 404);
        }

        $validator = Validator::make($request->all(), [
            'firstname' => 'required|string|min:2|max:50',
            'lastname' => 'required|string|min:2|max:50',
            'gender' => 'required|in:male,female',
            'email' => 'required|email|max:255|unique:users,email,' . $user->id,
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:255',
            'role_id' => 'required|integer|in:' . User::ROLE_AUTHOR . ',' . User::ROLE_ADMIN,
            'password' => 'nullable|string|min:8|max:100',
        ]);
        if ($validator->fails()) {
            return $this->errorResponse($validator->messages(), 422);
        }

        if ($guard = $this->guardAdminChange($user, (int) $request->role_id, 'demote')) {
            return $guard;
        }

        $user->firstname = $request->firstname;
        $user->lastname = $request->lastname;
        $user->gender = $request->gender;
        $user->email = $request->email;
        $user->phone = $request->phone;
        if ($request->has('address')) {
            $user->address = $request->address;
        }
        $user->role_id = (int) $request->role_id;
        if ($request->filled('password')) {
            $user->password = Hash::make($request->password);
            $user->tokens()->where('id', '!=', optional($request->user()->currentAccessToken())->id)->delete();
        }
        $user->save();

        return $this->successResponse($user->fresh(), "Updated successfully", 200);
    }

    /**
     * Stop an admin from removing their own admin access, or the journal's last admin.
     * Returns an error response to send back, or null when the change is allowed.
     */
    protected function guardAdminChange(User $user, int $newRoleId, string $action)
    {
        if (!$user->isAdmin() || $newRoleId === User::ROLE_ADMIN && $action !== 'delete') {
            return null;
        }
        if ((int) $user->id === (int) Auth::id()) {
            return $this->errorResponse(
                $action === 'delete' ? "You cannot delete your own account here" : "You cannot remove your own admin role",
                422
            );
        }
        if (User::where('role_id', User::ROLE_ADMIN)->count() <= 1) {
            return $this->errorResponse("The journal needs at least one admin", 422);
        }
        return null;
    }

    public function updateProfile(Request $request)
    {
        try{

            $validator = $this->validateProfile();
            if($validator->fails()){
               return $this->errorResponse($validator->messages(), 422);
            }


            $image = $request->file('image');
            $user = User::findOrFail(Auth::id());

            $imagePath = $user->image;
            if ($image) {
                $this->deleteStoredFileIfPath($user->image, 'images/');
                $imagePath = $image->store('images/users', 'public');
            }

            $user->firstname = $request->firstname;
            $user->lastname = $request->lastname;
            $user->gender = $request->gender;
            $user->address = $request->address;
            $user->phone = $request->phone;
            $user->email = $request->email;
            $user->image = $imagePath;
            $user->save();

            return $this->successResponse($user,"Updated successfully", 200);

        }catch(\Exception $e){
            return $this->errorResponse( $e->getMessage(), 404);
        }

    }


    /**
     * Delete a stored file from public disk if the given value is a path (not base64).
     */
    protected function deleteStoredFileIfPath($pathOrValue, $prefix)
    {
        if (empty($pathOrValue) || !is_string($pathOrValue)) {
            return;
        }
        $path = (substr($pathOrValue, 0, 8) === 'storage/') ? substr($pathOrValue, 8) : $pathOrValue;
        if (substr($path, 0, strlen($prefix)) === $prefix && strpos($path, '/') !== false) {
            Storage::disk('public')->delete($path);
        }
    }

    public function validateProfile(){
        return Validator::make(request()->all(), [
            'firstname' => 'required|string|min:2|max:50',
            'lastname' => 'required|string|min:2|max:50',
            'gender' => 'required|in:male,female',
            'email' => 'required|email|max:255|unique:users,email,' . Auth::id(),
            'image' => 'nullable|image|mimes:jpeg,jpg,png|max:1024',
        ]);
    }




    public function validateLogin(){
        return Validator::make(request()->all(), [
            'email' => 'required|string|email|max:255',
            'password' => 'required|string|min:6',
        ]);
    }

    public function validateRegister(){
        return Validator::make(request()->all(), [
            'firstname' => 'required|string|max:100',
            'lastname' => 'required|string|max:100',
            'gender' => 'required|in:male,female', 
            'email' => 'required|string|email|unique:users,email',
            'password' => 'required|string|min:6|confirmed'
        ]);
    }

    public function validateForgotPassword(){
        return Validator::make(request()->all(), [
            'email' => 'required|string|email|max:255'
        ]);
    }

    public function validateResetPassword(){
        return Validator::make(request()->all(), [
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', RulesPassword::defaults()]
        ]);
    }
    

}
