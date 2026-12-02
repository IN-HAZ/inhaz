<?php

namespace App\Filament\Resources;

use App\Enums\UserRole;
use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use App\Services\AccountModeration;
use Filament\Actions;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;

/** US-702 — user & driver management (search, block / unblock). */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = 'Utilisateurs';

    protected static ?string $modelLabel = 'Utilisateur';

    protected static ?string $modelLabelPlural = 'Utilisateurs';

    protected static ?string $slug = 'users';

    public static function blockAction(): Actions\Action
    {
        return Actions\Action::make('block')
            ->label('Bloquer')
            ->color('danger')
            ->icon('heroicon-o-no-symbol')
            ->requiresConfirmation()
            ->form([Textarea::make('reason')->label('Motif')->required()->maxLength(500)])
            ->visible(fn (User $record) => $record->is_active && ! $record->isAdmin())
            ->action(function (User $record, array $data) {
                app(AccountModeration::class)->block($record, $data['reason'], auth()->user());
                Notification::make()->title('Compte bloqué et déconnecté')->success()->send();
            });
    }

    public static function unblockAction(): Actions\Action
    {
        return Actions\Action::make('unblock')
            ->label('Débloquer')
            ->color('success')
            ->icon('heroicon-o-check')
            ->requiresConfirmation()
            ->visible(fn (User $record) => ! $record->is_active)
            ->action(function (User $record) {
                app(AccountModeration::class)->unblock($record, auth()->user());
                Notification::make()->title('Compte débloqué')->success()->send();
            });
    }

    public static function table(Tables\Table $table): Tables\Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('ID')->sortable(),
                Tables\Columns\TextColumn::make('name')->label('Nom')->searchable()->placeholder('—'),
                Tables\Columns\TextColumn::make('phone')->label('Téléphone')->searchable(),
                Tables\Columns\TextColumn::make('email')->label('Email')->searchable()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('role')->label('Rôle')->badge()
                    ->formatStateUsing(fn ($state) => $state instanceof UserRole ? $state->value : $state),
                Tables\Columns\TextColumn::make('driverProfile.status')->label('Chauffeur')->badge()->placeholder('—')
                    ->formatStateUsing(fn ($state) => $state?->value ?? $state),
                Tables\Columns\IconColumn::make('is_active')->label('Actif')->boolean(),
                Tables\Columns\TextColumn::make('created_at')->label('Inscrit le')->dateTime('d/m/Y')->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('role')->label('Rôle')
                    ->options(collect(UserRole::cases())->mapWithKeys(fn ($r) => [$r->value => $r->value])),
                Tables\Filters\TernaryFilter::make('is_active')->label('Actif'),
            ])
            ->actions([Actions\ViewAction::make(), self::blockAction(), self::unblockAction()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Compte')->columns(2)->components([
                TextEntry::make('name')->label('Nom')->placeholder('—'),
                TextEntry::make('phone')->label('Téléphone'),
                TextEntry::make('email')->label('Email')->placeholder('—'),
                TextEntry::make('role')->label('Rôle')->formatStateUsing(fn ($state) => $state instanceof UserRole ? $state->value : $state),
                IconEntry::make('is_active')->label('Actif')->boolean(),
                TextEntry::make('created_at')->label('Inscrit le')->dateTime('d/m/Y H:i'),
            ]),
            Section::make('Chauffeur')->columns(3)->visible(fn (User $record) => $record->driverProfile !== null)->components([
                TextEntry::make('driverProfile.status')->label('Statut')->formatStateUsing(fn ($state) => $state?->value ?? $state),
                TextEntry::make('driverProfile.commission_balance')->label('Commission due')->suffix(' MAD'),
                IconEntry::make('driverProfile.is_online')->label('En ligne')->boolean(),
            ]),
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'view' => Pages\ViewUser::route('/{record}'),
        ];
    }
}
