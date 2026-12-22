<?php

namespace App\Modules\Inbox\Http\Controllers;

use App\Core\Tasks\Inbox;
use App\Core\Tasks\Task;
use App\Core\Tasks\Tasks;
use App\Modules\Inbox\Http\Controllers\Concerns\ResolvesInboxUser;
use App\Modules\Inbox\Http\Requests\CancelTaskRequest;
use App\Modules\Inbox\Http\Requests\TaskActionRequest;
use App\Modules\Inbox\Http\Resources\TaskResource;
use Illuminate\Http\Request;

/**
 * Acciones sobre una tarea de la propia bandeja. Una tarea que no es de la persona (ni de sus roles) responde 404.
 * Cada acción envía la versión vista: si otra persona del mismo rol ya la tomó o cerró, responde 409.
 */
final class InboxTaskController
{
    use ResolvesInboxUser;

    public function __construct(
        private readonly Inbox $inbox,
        private readonly Tasks $tasks,
    ) {}

    public function start(TaskActionRequest $request, string $task): TaskResource
    {
        $model = $this->find($request, $task);
        $this->tasks->start($model, $this->user($request)->id, $request->integer('lock_version'));

        return new TaskResource($model->refresh());
    }

    public function complete(TaskActionRequest $request, string $task): TaskResource
    {
        $model = $this->find($request, $task);
        $this->tasks->complete($model, $this->user($request)->id, $request->integer('lock_version'));

        return new TaskResource($model->refresh());
    }

    public function cancel(CancelTaskRequest $request, string $task): TaskResource
    {
        $model = $this->find($request, $task);
        $this->tasks->cancel($model, $this->user($request)->id, $request->string('note')->toString(), $request->integer('lock_version'));

        return new TaskResource($model->refresh());
    }

    private function find(Request $request, string $id): Task
    {
        return $this->inbox->tasks($this->user($request))->whereKey($id)->firstOrFail();
    }
}
