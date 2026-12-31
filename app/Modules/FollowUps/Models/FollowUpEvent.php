<?php

namespace App\Modules\FollowUps\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $follow_up_id
 * @property string $kind
 * @property string|null $channel
 * @property bool|null $reached
 * @property string|null $note
 * @property string|null $outbound_message_id
 * @property CarbonImmutable $created_at
 */
#[Fillable(['follow_up_id', 'kind', 'channel', 'reached', 'note', 'outbound_message_id', 'created_by'])]
class FollowUpEvent extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['note'];

    protected function casts(): array
    {
        return ['reached' => 'boolean', 'created_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
