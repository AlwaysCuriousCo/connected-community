<?php

namespace App\Models\Concerns;

use App\Enums\Delivery;
use App\Enums\Feature;
use App\Enums\NotificationTopic;
use App\Enums\Role;
use App\Models\QuestionInvite;
use App\Models\User;
use App\Notifications\SkillQuestion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Puts a question in front of a few people who listed the skill it is about.
 * A few at a time, taking turns, so knowing something never becomes a burden.
 */
trait AsksWhoKnows
{
    /**
     * @return HasMany<QuestionInvite, $this>
     */
    public function invites(): HasMany
    {
        return $this->hasMany(QuestionInvite::class);
    }

    public function askWhoKnows(int $people = 5): void
    {
        if (! Feature::AskWhoKnows->enabled() || ! $this->type->is_question || $this->solved_at || $this->isHidden() || $this->terms->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($people): void {
            // One round at a time, so two saves do not ask twice as many.
            static::query()->whereKey($this)->lockForUpdate()->value('id');

            $this->peopleWhoKnow()->limit(100)->get()
                ->reject(fn (User $user): bool => $user->deliveryFor(NotificationTopic::SkillQuestions) === Delivery::Never)
                ->take($people)
                ->each(function (User $user): void {
                    $this->invites()->create(['user_id' => $user->getKey()]);
                    $user->notify(new SkillQuestion($this));
                });
        });
    }

    /**
     * Members who listed one of its skills, those asked longest ago first.
     *
     * @return Builder<User>
     */
    private function peopleWhoKnow(): Builder
    {
        return User::query()->reachable()->members()
            ->withAnyTerm($this->terms->modelKeys())
            ->whereKeyNot($this->user_id)
            // They hear about every question already.
            ->whereDoesntHave('roles', fn (Builder $query) => $query->whereIn('name', array_column(Role::panels()['community'], 'value')))
            ->whereNotIn('users.id', QuestionInvite::query()->select('user_id')
                ->where('post_id', $this->getKey())
                ->orWhere('created_at', '>', now()->subDays(3)))
            ->orderBy(QuestionInvite::query()->selectRaw("coalesce(max(created_at), '2000-01-01')")->whereColumn('user_id', 'users.id'))
            ->orderBy('users.id');
    }
}
