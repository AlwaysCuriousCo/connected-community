<?php

namespace App\Livewire;

use App\Filament\Community\Resources\Pages\PageResource;
use App\Filament\Community\Resources\Pages\Support\Blocks;
use App\Models\Page;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Enums\Width;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Edits a page's content from the page itself: all of it, or the one block
 * whose pencil was pressed (see page-blocks). Both use the panel's own block
 * forms. Saving reloads the page, so what shows is what visitors get.
 */
class PageEditor extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    #[Locked]
    public Page $page;

    public function editPageAction(): Action
    {
        return $this->editAction('editPage')
            ->label('Edit page')
            ->modalHeading('Edit page')
            ->schema([
                TextInput::make('title')->required()->maxLength(255),
                Blocks::builder('blocks', Blocks::all())->label('Content'),
            ])
            ->successRedirectUrl(fn (): string => $this->page->url());
    }

    public function editBlockAction(): Action
    {
        return $this->editAction('editBlock')
            ->modalHeading(fn (array $arguments): string => 'Edit '.Str::lower(Str::headline($this->block($arguments)['type'] ?? 'block')))
            ->schema([
                Blocks::builder('blocks', Blocks::all(), collapsed: false)
                    ->hiddenLabel()
                    ->addable(false)
                    ->deletable(false)
                    ->reorderable(false)
                    ->cloneable(false)
                    ->collapsible(false),
            ])
            ->fillForm(fn (array $arguments): array => ['blocks' => array_filter([$this->block($arguments)])])
            ->using(function (array $data, array $arguments, Action $action): void {
                $block = array_values($data['blocks'])[0] ?? null;

                // Read again so that someone else's changes to other blocks are kept.
                $this->page->refresh();

                if ($block === null || $this->block($arguments) === null) {
                    Notification::make()->danger()->title('This block is no longer on the page')->body('Reload the page to see the latest version.')->send();
                    $action->halt();
                }

                $this->page->update(['blocks' => Page::replaceBlock($this->page->blocks, $arguments['key'], $block)]);

                // The view scrolls back to it. An #anchor in the address would not reload the page.
                session()->flash('edited_block', $arguments['key']);
            })
            ->successRedirectUrl(fn (): string => $this->page->url());
    }

    public function render(): View
    {
        return view('livewire.page-editor', ['settingsUrl' => PageResource::getUrl('edit', ['record' => $this->page], panel: 'community')]);
    }

    /** Checked again on every request, so losing the role closes an editor that is already open. */
    private function editAction(string $name): EditAction
    {
        return EditAction::make($name)
            ->record($this->page)
            ->authorize('update')
            ->slideOver()
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalDescription(fn (): ?string => $this->page->isPublished() ? 'Visitors see your changes as soon as you save, but never the sample content in new blocks.' : null)
            ->closeModalByClickingAway(false);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{type: string, data: array<string, mixed>}|null
     */
    private function block(array $arguments): ?array
    {
        return Page::findBlock($this->page->blocks ?? [], (string) ($arguments['key'] ?? ''));
    }
}
