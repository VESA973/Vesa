<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Project;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProject extends EditRecord
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('capture')
                ->label('Refaire la capture')
                ->icon('heroicon-o-camera')
                ->color('gray')
                ->visible(fn (Project $record): bool => filled($record->url))
                ->action(fn (Project $record) => ProjectResource::captureScreenshot($record)),
            DeleteAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        ProjectResource::captureMissingScreenshot($this->getRecord());
    }
}
