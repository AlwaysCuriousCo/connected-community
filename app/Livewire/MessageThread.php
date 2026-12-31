<?php

namespace App\Livewire;

use Illuminate\View\View;

/**
 * A private conversation in the member panel: the same rules as every other
 * conversation, drawn as a chat with the panel's own components.
 */
class MessageThread extends ConversationThread
{
    /** Tells the page around it that its list of conversations changed. */
    public const CHANGED = 'messages-changed';

    /** Scrolls to the new message. Edits and deletions leave the reader where they are. */
    public const SENT = 'message-sent';

    public function post(): void
    {
        parent::post();
        $this->dispatch(self::CHANGED);
        $this->dispatch(self::SENT);
    }

    public function saveEdit(): void
    {
        parent::saveEdit();
        $this->dispatch(self::CHANGED);
    }

    public function remove(int $id): void
    {
        parent::remove($id);
        $this->dispatch(self::CHANGED);
    }

    public function render(): View
    {
        return view('filament.member.messages.thread', parent::render()->getData());
    }
}
