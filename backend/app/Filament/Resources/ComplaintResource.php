<?php

namespace App\Filament\Resources;

use App\Enums\ComplaintCategory;
use App\Enums\ComplaintStatus;
use App\Filament\Resources\ComplaintResource\Pages;
use App\Models\Complaint;
use Filament\Actions;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Illuminate\Support\HtmlString;

/** US-703 — complaint & dispute resolution queue. */
class ComplaintResource extends Resource
{
    protected static ?string $model = Complaint::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?string $navigationLabel = 'Litiges';

    protected static ?string $modelLabel = 'Litige';

    protected static ?string $modelLabelPlural = 'Litiges';

    protected static ?string $slug = 'complaints';

    public static function getNavigationBadge(): ?string
    {
        $open = Complaint::whereIn('status', [ComplaintStatus::Open, ComplaintStatus::UnderInvestigation])->count();

        return $open ? (string) $open : null;
    }

    public static function statusColor(ComplaintStatus $s): string
    {
        return match ($s) {
            ComplaintStatus::Open => 'danger',
            ComplaintStatus::UnderInvestigation => 'warning',
            ComplaintStatus::Resolved => 'success',
            ComplaintStatus::Dismissed => 'gray',
        };
    }

    public static function categoryLabel(ComplaintCategory $c): string
    {
        return match ($c) {
            ComplaintCategory::Damage => 'Colis endommagé',
            ComplaintCategory::Delay => 'Retard',
            ComplaintCategory::Unprofessional => 'Comportement',
            ComplaintCategory::PaymentIssue => 'Paiement',
            ComplaintCategory::Other => 'Autre',
        };
    }

    public static function table(Tables\Table $table): Tables\Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('ID')->sortable(),
                Tables\Columns\TextColumn::make('trip_id')->label('Trajet')->prefix('#'),
                Tables\Columns\TextColumn::make('complainant.name')->label('Plaignant')->searchable()->placeholder('—'),
                Tables\Columns\TextColumn::make('against.name')->label('Mis en cause')->placeholder('—'),
                Tables\Columns\TextColumn::make('category')->label('Catégorie')->badge()
                    ->formatStateUsing(fn (ComplaintCategory $state) => self::categoryLabel($state)),
                Tables\Columns\TextColumn::make('status')->label('Statut')->badge()
                    ->color(fn (ComplaintStatus $state) => self::statusColor($state))
                    ->formatStateUsing(fn (ComplaintStatus $state) => $state->value),
                Tables\Columns\TextColumn::make('created_at')->label('Créé le')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('Statut')
                    ->options(collect(ComplaintStatus::cases())->mapWithKeys(fn ($c) => [$c->value => $c->value])),
                Tables\Filters\SelectFilter::make('category')->label('Catégorie')
                    ->options(collect(ComplaintCategory::cases())->mapWithKeys(fn ($c) => [$c->value => self::categoryLabel($c)])),
            ])
            ->actions([Actions\ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Litige')->columns(2)->components([
                TextEntry::make('status')->label('Statut')->badge()
                    ->color(fn (ComplaintStatus $state) => self::statusColor($state))
                    ->formatStateUsing(fn (ComplaintStatus $state) => $state->value),
                TextEntry::make('category')->label('Catégorie')
                    ->formatStateUsing(fn (ComplaintCategory $state) => self::categoryLabel($state)),
                TextEntry::make('complainant.name')->label('Plaignant')
                    ->formatStateUsing(fn ($state, Complaint $record) => "{$state} ({$record->complainant?->phone})"),
                TextEntry::make('against.name')->label('Mis en cause')
                    ->formatStateUsing(fn ($state, Complaint $record) => "{$state} ({$record->against?->phone})"),
                TextEntry::make('description')->label('Description')->columnSpanFull(),
                TextEntry::make('photo_paths')->label('Photos')->columnSpanFull()
                    ->state(fn (Complaint $record) => new HtmlString(collect($record->photo_paths ?? [])
                        ->keys()
                        ->map(fn ($i) => '<a class="underline text-primary-600" target="_blank" href="'.e(route('complaints.photo', [$record, $i])).'">Photo '.($i + 1).'</a>')
                        ->implode(' · ') ?: '—')),
                TextEntry::make('admin_notes')->label('Notes admin')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Trajet')->columns(3)->components([
                TextEntry::make('trip.id')->label('Trajet')->prefix('#'),
                TextEntry::make('trip.status')->label('Statut du trajet')->formatStateUsing(fn ($state) => $state?->value ?? $state),
                TextEntry::make('trip.agreed_price')->label('Prix convenu')->suffix(' MAD'),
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
            'index' => Pages\ListComplaints::route('/'),
            'view' => Pages\ViewComplaint::route('/{record}'),
        ];
    }
}
