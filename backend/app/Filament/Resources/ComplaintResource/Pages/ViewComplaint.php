<?php

namespace App\Filament\Resources\ComplaintResource\Pages;

use App\Enums\ComplaintStatus;
use App\Filament\Resources\ComplaintResource;
use App\Models\AuditLog;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewComplaint extends ViewRecord
{
    protected static string $resource = ComplaintResource::class;

    protected static ?string $title = 'Détails du litige';

    private function moveTo(ComplaintStatus $to, ?string $notes, string $label): void
    {
        $old = $this->record->only(['status', 'admin_notes']);
        $this->record->update([
            'status' => $to,
            'admin_notes' => $notes !== null && $notes !== '' ? trim(($this->record->admin_notes ? $this->record->admin_notes."\n" : '').$notes) : $this->record->admin_notes,
        ]);
        AuditLog::record('complaint.'.$to->value, $this->record, $old, $this->record->only(['status', 'admin_notes']), auth()->user());
        Notification::make()->title($label)->success()->send();
    }

    private function isClosed(): bool
    {
        return in_array($this->record->status, [ComplaintStatus::Resolved, ComplaintStatus::Dismissed], true);
    }

    protected function getHeaderActions(): array
    {
        $notes = fn (bool $required) => [Textarea::make('notes')->label('Notes / décision')->required($required)->maxLength(2000)];

        return [
            Action::make('investigate')
                ->label('Prendre en charge')
                ->color('warning')
                ->icon('heroicon-o-magnifying-glass')
                ->visible(fn () => $this->record->status === ComplaintStatus::Open)
                ->form($notes(false))
                ->action(fn (array $data) => $this->moveTo(ComplaintStatus::UnderInvestigation, $data['notes'] ?? null, 'Litige en cours d\'investigation')),
            Action::make('resolve')
                ->label('Résoudre')
                ->color('success')
                ->icon('heroicon-o-check-circle')
                ->visible(fn () => ! $this->isClosed())
                ->form($notes(true))
                ->action(fn (array $data) => $this->moveTo(ComplaintStatus::Resolved, $data['notes'], 'Litige résolu')),
            Action::make('dismiss')
                ->label('Classer sans suite')
                ->color('gray')
                ->icon('heroicon-o-x-circle')
                ->visible(fn () => ! $this->isClosed())
                ->form($notes(true))
                ->action(fn (array $data) => $this->moveTo(ComplaintStatus::Dismissed, $data['notes'], 'Litige classé')),
        ];
    }
}
