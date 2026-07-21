<?php

namespace Slimani\MediaManager\Tests\Components;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Schemas\Schema;
use Livewire\Component;
use Slimani\MediaManager\Form\RichEditor\MediaManagerRichContentPlugin;

/**
 * Provides a minimal RichEditor host for media browser integration tests.
 */
class TestMediaRichEditorForm extends Component implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;

    public array $data = [];

    /**
     * Initialize the test form state.
     */
    public function mount(): void
    {
        $this->form->fill();
    }

    /**
     * Define a RichEditor using the Media Manager integration.
     */
    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                RichEditor::make('content')
                    ->plugins([
                        MediaManagerRichContentPlugin::make(),
                    ]),
            ])
            ->statePath('data');
    }

    /**
     * Render the test form.
     */
    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}
