<?php

namespace App\Filament\Pages;

use App\Models\AuditLog;
use App\Services\SystemSettings;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/** US-704 — commission rate, debt cap, minimum price and pricing grid. */
class PlatformSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Paramètres';

    protected static ?string $title = 'Paramètres de la plateforme';

    protected static ?string $slug = 'settings';

    protected string $view = 'filament.pages.platform-settings';

    public const VEHICLES = ['moto' => 'Moto', 'triporteur' => 'Triporteur', 'fourgonnette' => 'Fourgonnette', 'camion' => 'Camion'];

    public ?array $data = [];

    public function mount(): void
    {
        $s = app(SystemSettings::class);
        $this->form->fill([
            'commission_rate' => $s->float(SystemSettings::COMMISSION_RATE),
            'max_driver_debt' => $s->float(SystemSettings::MAX_DRIVER_DEBT),
            'min_price' => $s->float(SystemSettings::MIN_PRICE),
            // Defaults fill vehicles missing from an older stored grid.
            'pricing_grid' => array_merge(SystemSettings::defaults()[SystemSettings::PRICING_GRID], $s->get(SystemSettings::PRICING_GRID, [])),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Commission & limites')->columns(3)->components([
                    TextInput::make('commission_rate')->label('Taux de commission (%)')->numeric()->minValue(0)->maxValue(50)->required(),
                    TextInput::make('max_driver_debt')->label('Dette max. chauffeur (MAD)')->numeric()->minValue(0)->required(),
                    TextInput::make('min_price')->label('Prix minimum (MAD)')->numeric()->minValue(1)->required(),
                ]),
                Section::make('Grille tarifaire (prix recommandé = base + km × tarif)')->components(
                    collect(self::VEHICLES)->map(fn ($label, $key) => Grid::make(2)->components([
                        TextInput::make("pricing_grid.{$key}.base")->label("{$label} — base (MAD)")->numeric()->minValue(0)->required(),
                        TextInput::make("pricing_grid.{$key}.per_km")->label("{$label} — par km (MAD)")->numeric()->minValue(0)->required(),
                    ]))->values()->all()
                ),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $s = app(SystemSettings::class);
        $before = $s->all();

        $grid = collect($data['pricing_grid'])->map(fn ($v) => ['base' => (float) $v['base'], 'per_km' => (float) $v['per_km']])->all();
        $s->set(SystemSettings::COMMISSION_RATE, (float) $data['commission_rate'], auth()->user());
        $s->set(SystemSettings::MAX_DRIVER_DEBT, (float) $data['max_driver_debt'], auth()->user());
        $s->set(SystemSettings::MIN_PRICE, (float) $data['min_price'], auth()->user());
        $s->set(SystemSettings::PRICING_GRID, $grid, auth()->user());

        AuditLog::record('settings.updated', null, $before, $s->all(), auth()->user());
        Notification::make()->title('Paramètres enregistrés')->success()->send();
    }
}
