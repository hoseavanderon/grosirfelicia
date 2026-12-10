<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductResource\Pages;
use App\Filament\Resources\ProductResource\RelationManagers;
use App\Models\Product;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use App\Support\CopyNameSuggester;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Illuminate\Support\Facades\Auth;
use Filament\Tables\Filters\QueryBuilder;
use Filament\Forms\Components\HasManyRepeater;
use Filament\Forms\Components\DatePicker;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $navigationLabel = 'Produk';

    protected static ?string $navigationIcon = 'heroicon-o-cube';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Select::make('category_id')
                    ->label('Kategori')
                    ->options(\App\Models\Category::all()->pluck('category', 'id'))
                    ->required(),

                Select::make('brand_id')
                    ->label('Provider')
                    ->options(\App\Models\Brand::all()->pluck('brand', 'id'))
                    ->required(),

                TextInput::make('nama_produk')
                    ->label('Nama Barang')
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (?string $state, Set $set, Get $get): void {
                        $suggestion = (new CopyNameSuggester())->suggest($state);
                        $current = trim((string) $get('nama_copy'));
                        $previous = (string) $get('nama_copy_suggestion');

                        if ($current === '' || $current === $previous) {
                            $set('nama_copy', $suggestion);
                        }

                        $set('nama_copy_suggestion', $suggestion);
                    }),

                Hidden::make('nama_copy_suggestion')
                    ->dehydrated(false)
                    ->default(fn (?Product $record) => (new CopyNameSuggester())->suggest($record?->nama_produk)),

                TextInput::make('nama_copy')
                    ->label('Hasil Copy')
                    ->helperText('Nama pendek di list harga. Terisi otomatis dari nama barang, masih bisa diubah.')
                    ->maxLength(255),

                TextInput::make('harga_jual')
                    ->numeric()
                    ->label('Harga Jual')
                    ->required(),
                
                HasManyRepeater::make('detailProducts')
                    ->label('Stok Produk')
                    ->schema([
                        DatePicker::make('expired')
                            ->required()
                            ->label('Tanggal Expired')
                            ->displayFormat('d-m-Y'),
        
                        TextInput::make('stok')
                            ->required()
                            ->numeric()
                            ->label('Jumlah Stok'),
                    ])
                    ->createItemButtonLabel('Tambah Stok Baru')
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('No')
                    ->rowIndex(),
                TextColumn::make('brand.brand')->label('Merk'),
                TextColumn::make('nama_produk')->searchable()->label('Nama'),
                TextInputColumn::make('nama_copy')
                    ->label('Hasil Copy')
                    ->searchable()
                    ->rules(['nullable', 'max:255'])
                    ->afterStateUpdated(function (): void {
                        Notification::make()
                            ->success()
                            ->title('Hasil copy disimpan')
                            ->send();
                    }),
                TextColumn::make('harga_jual')
                    ->label('Harga')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('total_stok')
                    ->label('Total Stok')
                    ->getStateUsing(function ($record) {
                        return $record->detailProducts->sum('stok'); // pastikan relasinya 'detailProducts'
                    }),
            ])
            ->filters([
                QueryBuilder::make('user_id') 
                    ->label('User ID')  
                    ->query(fn ($query) => $query->where('user_id', Auth::id())), 
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
                Tables\Actions\ViewAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }

    public static function applyFilters(Builder $query): Builder
    {
        return $query->where('user_id', Auth::id());
    }
}
