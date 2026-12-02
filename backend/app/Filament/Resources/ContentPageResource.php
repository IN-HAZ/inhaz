<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContentPageResource\Pages;
use App\Models\ContentPage;
use Filament\Actions;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Illuminate\Validation\Rules\Unique;

/** US-704 / EPIC-09 — legal & informational pages (privacy, terms, about). */
class ContentPageResource extends Resource
{
    protected static ?string $model = ContentPage::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Pages de contenu';

    protected static ?string $modelLabel = 'Page';

    protected static ?string $slug = 'content-pages';

    public const LOCALES = ['fr' => 'Français', 'ar' => 'العربية', 'en' => 'English'];

    public const SLUGS = ['privacy' => 'Politique de confidentialité', 'terms' => 'Conditions d\'utilisation', 'about' => 'À propos'];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('slug')->label('Page')->options(self::SLUGS)->required(),
            Select::make('locale')->label('Langue')->options(self::LOCALES)->required()
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, $get) => $rule->where('slug', $get('slug'))),
            TextInput::make('title')->label('Titre')->required()->maxLength(255)->columnSpanFull(),
            MarkdownEditor::make('body_md')->label('Contenu (Markdown)')->required()->columnSpanFull(),
        ]);
    }

    public static function table(Tables\Table $table): Tables\Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('slug')->label('Page')->formatStateUsing(fn ($state) => self::SLUGS[$state] ?? $state),
                Tables\Columns\TextColumn::make('locale')->label('Langue')->badge(),
                Tables\Columns\TextColumn::make('title')->label('Titre')->searchable(),
                Tables\Columns\TextColumn::make('updated_at')->label('Modifié le')->dateTime('d/m/Y H:i'),
            ])
            ->actions([Actions\EditAction::make(), Actions\DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListContentPages::route('/'),
            'create' => Pages\CreateContentPage::route('/create'),
            'edit' => Pages\EditContentPage::route('/{record}/edit'),
        ];
    }
}
