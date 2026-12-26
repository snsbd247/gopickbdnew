<?php

namespace App\Services\Hrm;

use App\Models\Employee;
use App\Models\StaffTask;
use App\Models\StaffTaskEvent;
use App\Models\User;
use Filament\Notifications\Actions\Action as NotifyAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * স্টাফের কাজ (v1.43.0, মালিক 2026-12-26): কাজ দেয়া, স্ট্যাটাস বদল, মন্তব্য — প্রতিটা ঘটনা ইতিহাসে।
 * Tasks পার্মিশন যার আছে সে কাজ দেয়; যাকে দেয়া সে My HR থেকে নিজের কাজের স্ট্যাটাস বদলায় আর মন্তব্য লেখে।
 */
class TaskService
{
    public function create(array $data, ?User $by = null): StaffTask
    {
        return DB::transaction(function () use ($data, $by) {
            $t = StaffTask::create([
                'title' => $data['title'], 'description' => $data['description'] ?? null, 'employee_id' => (int) $data['employee_id'],
                'assigned_by' => $by?->id, 'priority' => array_key_exists($data['priority'] ?? '', StaffTask::PRIORITIES) ? $data['priority'] : 'normal',
                'status' => 'todo', 'due_date' => $data['due_date'] ?? null, 'attachments' => $data['attachments'] ?? null,
            ]);
            $this->log($t, $by, 'created', null, 'todo');
            $this->notify($t, 'New task: '.$t->title, $by);

            return $t;
        });
    }

    /** ফর্মে বদল (শিরোনাম, তারিখ, কাকে) — কাকে বদলালে ইতিহাসে "reassigned" */
    public function update(StaffTask $t, array $data, ?User $by = null): StaffTask
    {
        return DB::transaction(function () use ($t, $data, $by) {
            $from = $t->employee_id;
            $t->fill(collect($data)->only(['title', 'description', 'employee_id', 'priority', 'due_date', 'attachments'])->all());
            $dirty = array_keys($t->getDirty());
            $t->save();
            if ($t->employee_id !== $from) {
                $this->log($t, $by, 'reassigned', null, null, 'From '.(Employee::withoutGlobalScopes()->find($from)?->name ?? '—').' to '.$t->employee?->name);
                $this->notify($t, 'Task given to you: '.$t->title, $by);
            } elseif ($dirty) {
                $this->log($t, $by, 'edited', null, null, 'Changed '.implode(', ', array_map(fn ($k) => str_replace('_', ' ', $k), $dirty)));
            }

            return $t;
        });
    }

    public function setStatus(StaffTask $t, string $status, ?User $by = null, ?string $comment = null): StaffTask
    {
        if (! array_key_exists($status, StaffTask::STATUSES)) {
            throw new RuntimeException('Unknown task status.');
        }
        if ($t->status === $status) {
            if ($comment) {
                $this->comment($t, $comment, $by);
            }

            return $t;
        }

        return DB::transaction(function () use ($t, $status, $by, $comment) {
            $from = $t->status;
            $t->update(['status' => $status, 'completed_at' => $status === 'done' ? now() : null]);
            $this->log($t, $by, 'status', $from, $status, $comment ?: null);
            // স্টাফ নিজে বদলালে যিনি কাজ দিয়েছেন তাকে জানানো
            if ($t->assigner && $t->assigner->id !== $by?->id) {
                Notification::make()->title($t->employee?->name.': '.StaffTask::STATUSES[$status])->body($t->title)
                    ->icon('heroicon-o-clipboard-document-check')
                    ->actions([NotifyAction::make('open')->label('Open task')->url(\App\Filament\Resources\StaffTaskResource::getUrl('view', ['record' => $t]))->markAsRead()])
                    ->sendToDatabase($t->assigner);
            }

            return $t;
        });
    }

    public function comment(StaffTask $t, string $body, ?User $by = null): StaffTaskEvent
    {
        $body = trim($body);
        if ($body === '') {
            throw new RuntimeException('Write a comment first.');
        }

        return $this->log($t, $by, 'comment', null, null, mb_substr($body, 0, 2000));
    }

    /** এই ইউজার কাজটা দেখতে/বদলাতে পারে? (Tasks পার্মিশন, বা নিজের কাজ) */
    public static function canWork(StaffTask $t, ?User $u): bool
    {
        if (! $u) {
            return false;
        }

        return \App\Support\Permissions::allows($u, 'tasks') || ($t->employee && $t->employee->user_id === $u->id);
    }

    private function log(StaffTask $t, ?User $by, string $type, ?string $from = null, ?string $to = null, ?string $body = null): StaffTaskEvent
    {
        return StaffTaskEvent::create(['staff_task_id' => $t->id, 'user_id' => $by?->id, 'type' => $type, 'from_status' => $from, 'to_status' => $to, 'body' => $body]);
    }

    private function notify(StaffTask $t, string $title, ?User $by): void
    {
        $user = $t->employee?->user;
        if (! $user || $user->id === $by?->id) {
            return;
        }
        Notification::make()->title($title)->body($t->due_date ? 'Due '.$t->due_date->format('M j') : null)->icon('heroicon-o-clipboard-document-list')
            ->actions([NotifyAction::make('open')->label('My tasks')->url(\App\Filament\Pages\MyHr::getUrl())->markAsRead()])
            ->sendToDatabase($user);
    }
}
