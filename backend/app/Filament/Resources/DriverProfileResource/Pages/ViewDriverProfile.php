<?php

namespace App\Filament\Resources\DriverProfileResource\Pages;

use App\Enums\DriverProfileStatus;
use App\Filament\Resources\DriverProfileResource;
use App\Services\CommissionLedger;
use App\Services\DriverVerificationService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewDriverProfile extends ViewRecord
{
    protected static string $resource = DriverProfileResource::class;

    protected static ?string $title = 'Détails du Chauffeur';

    protected function getHeaderActions(): array
    {
        return [
            // Spec 07 §2.4 — admin records an out-of-band commission payment.
            Action::make('settleCommission')
                ->label('Régler la commission')
                ->color('warning')
                ->icon('heroicon-o-banknotes')
                ->modalHeading(fn (): string => 'Régler la commission (dû : '.number_format((float) $this->record->commission_balance, 2).' MAD)')
                ->form([
                    TextInput::make('amount')
                        ->label('Montant reçu (MAD)')
                        ->numeric()
                        ->minValue(0.01)
                        ->required(),
                    TextInput::make('reference_number')
                        ->label('Référence du paiement')
                        ->required()
                        ->maxLength(255),
                ])
                ->visible(fn (): bool => (float) $this->record->commission_balance > 0)
                ->action(function (array $data) {
                    try {
                        $settlement = app(CommissionLedger::class)->settle(
                            $this->record, (float) $data['amount'], $data['reference_number'], auth()->user()
                        );
                    } catch (\DomainException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }

                    $this->record->refresh();

                    Notification::make()
                        ->title('Règlement enregistré : '.$settlement->amount.' MAD')
                        ->success()
                        ->send();
                }),

            Action::make('approve')
                ->label('Approuver')
                ->color('success')
                ->icon('heroicon-o-check-circle')
                ->requiresConfirmation()
                ->modalHeading('Approuver ce chauffeur ?')
                ->modalDescription('Le chauffeur pourra recevoir des courses.')
                ->visible(fn (): bool => $this->record->status !== DriverProfileStatus::Approved)
                ->action(function () {
                    app(DriverVerificationService::class)
                        ->approveDriver($this->record, auth()->id());

                    Notification::make()
                        ->title('Chauffeur approuvé')
                        ->success()
                        ->send();
                }),

            Action::make('reject')
                ->label('Rejeter')
                ->color('danger')
                ->icon('heroicon-o-x-circle')
                ->requiresConfirmation()
                ->modalHeading('Rejeter ce chauffeur')
                ->form([
                    Textarea::make('rejection_reason')
                        ->label('Raison du rejet')
                        ->required()
                        ->maxLength(500),
                ])
                ->visible(fn (): bool => $this->record->status !== DriverProfileStatus::Approved)
                ->action(function (array $data) {
                    app(DriverVerificationService::class)
                        ->rejectDriver($this->record, auth()->id(), $data['rejection_reason']);

                    Notification::make()
                        ->title('Chauffeur rejeté')
                        ->success()
                        ->send();
                }),
        ];
    }
}
