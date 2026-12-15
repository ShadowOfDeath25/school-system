<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\ResetPasswordRequest;
use App\Http\Requests\User\RoleRequest;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Traits\HasCRUD;
use App\Traits\HasFilters;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    use HasCRUD, HasFilters;

    protected string $model = User::class;

    protected string $storeRequest = StoreUserRequest::class;

    protected string $updateRequest = UpdateUserRequest::class;

    protected string $resource = UserResource::class;

    protected array $filterable = ['roles'];

    protected array $searchable = [
        'name', 'email',
    ];

    public function resetPassword(ResetPasswordRequest $request, User $user)
    {
        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'لا يمكنك إعادة تعيين كلمة المرور الخاصة بك من هنا'], 422);
        }

        $user->update(['password' => Hash::make($request->validated()['password'])]);

        return response()->json(['message' => 'تمت إعادة تعيين كلمة المرور بنجاح']);
    }

    public function assignRole(RoleRequest $request, User $user)
    {
        $roles = $request->validated();
        $user->assignRole($roles);
        $user->save();

        return response()->json(['message' => 'Role was assigned successfully', 'user' => UserResource::make($user)]);
    }

    public function syncRole(RoleRequest $request, User $user)
    {
        $roles = $request->validated();
        $user->syncRoles($roles);

        return response()->json(['message' => 'Role was synced successfully', 'user' => UserResource::make($user)]);
    }

    public function removeRole(RoleRequest $request, User $user)
    {

        $roles = $request->validated();
        foreach ($roles as $role) {
            $user->removeRole($role);
        }

        return response()->json(['message' => 'Role was removed successfully', 'user' => UserResource::make($user)]);
    }
}
