<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FaqItemResource\Pages;
use App\Models\FaqItem;
use Filament\Actions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;

/** US-704 / US-903 — help centre FAQ. */
class FaqItemResource extends Resource
{
    protected static ?string $model = FaqItem::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static ?string $navigationLabel = 'FAQ';

    protected static ?string $modelLabel = 'Question';

    protected static ?string $slug = 'faq';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('category')->label('Catégorie')->required()->maxLength(100),
            Select::make('locale')->label('Langue')->options(ContentPageResource::LOCALES)->default('fr')->required(),
            TextInput::make('question')->label('Question')->required()->maxLength(255)->columnSpanFull(),
            Textarea::make('answer')->label('Réponse')->required()->rows(5)->columnSpanFull(),
            TextInput::make('sort_order')->label('Ordre')->numeric()->default(0),
        ]);
    }

    public static function table(Tables\Table $table): Tables\Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                Tables\Columns\TextColumn::make('category')->label('Catégorie')->badge(),
                Tables\Columns\TextColumn::make('locale')->label('Langue'),
                Tables\Columns\TextColumn::make('question')->label('Question')->searchable()->limit(70),
            ])
            ->filters([Tables\Filters\SelectFilter::make('locale')->options(ContentPageResource::LOCALES)])
            ->actions([Actions\EditAction::make(), Actions\DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFaqItems::route('/'),
            'create' => Pages\CreateFaqItem::route('/create'),
            'edit' => Pages\EditFaqItem::route('/{record}/edit'),
        ];
    }
}
