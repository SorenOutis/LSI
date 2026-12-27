<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\Concerns\SyncsSectionProgress;
use App\Filament\Resources\Users\UserResource;
use App\Models\Workspace;
use App\Support\WorkspaceContext;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    use SyncsSectionProgress;

    protected static string $resource = UserResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (! ($data['is_admin'] ?? false)) {
            $workspace = app(WorkspaceContext::class)->workspace();
            if (! $workspace instanceof Workspace && auth()->user()?->current_workspace_id) {
                $workspace = Workspace::query()->find(auth()->user()->current_workspace_id);
            }

            if ($workspace instanceof Workspace && ! $workspace->canAcceptStudent()) {
                Notification::make()
                    ->title('Student limit reached')
                    ->body($workspace->studentLimitExceededMessage())
                    ->danger()
                    ->send();

                $this->halt();
            }
        }

        return $this->extractSectionProgressRows($data);
    }

    protected function afterCreate(): void
    {
        $this->persistSectionProgress();
    }
}
