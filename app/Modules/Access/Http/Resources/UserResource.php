<?php

namespace App\Modules\Access\Http\Resources;

use App\Models\User;
use App\Modules\Access\Application\SaveUser;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'status' => $this->status,
            'roles' => $this->getRoleNames()->sort()->values(),
            'branch_ids' => app(SaveUser::class)->branchIdsOf($this->resource),
            'mfa_enabled' => $this->hasMfaEnabled(),
            'is_self' => $request->user()?->is($this->resource) ?? false,
        ];
    }
}
