<?php

namespace App\Filament\Resources\Vouchers\Schemas;

use App\Models\Voucher;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class VoucherForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Voucher Code Details')
                ->description('Create promo or scholarship codes learners can redeem at checkout.')
                ->columnSpanFull()
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('code')
                            ->label('Voucher Code')
                            ->required()
                            ->maxLength(40)
                            ->unique(ignoreRecord: true)
                            ->extraInputAttributes(['class' => 'uppercase font-mono'])
                            ->dehydrateStateUsing(fn (?string $state): string => Voucher::normalizeCode((string) $state))
                            ->placeholder('e.g. SCHOLAR100')
                            ->helperText('Automatically stored in uppercase. Learners enter this at checkout.')
                            ->suffixAction(
                                Action::make('generate')
                                    ->label('Generate')
                                    ->icon(Heroicon::OutlinedSparkles)
                                    ->action(fn (Set $set) => $set('code', Voucher::generateRandomCode()))
                            )
                            ->columnSpan(1),

                        TextInput::make('name')
                            ->label('Campaign / Label')
                            ->maxLength(120)
                            ->placeholder('e.g. Batch 2026 Scholarship')
                            ->columnSpan(1),

                        Select::make('discount_type')
                            ->label('Discount Type')
                            ->options([
                                Voucher::DISCOUNT_FREE => '100% Free (Scholarship)',
                                Voucher::DISCOUNT_PERCENT => 'Percentage Off (%)',
                                Voucher::DISCOUNT_FIXED => 'Fixed Amount Off (₱)',
                            ])
                            ->default(Voucher::DISCOUNT_FREE)
                            ->required()
                            ->live()
                            ->columnSpan(1),

                        TextInput::make('discount_value')
                            ->label(fn (Get $get): string => $get('discount_type') === Voucher::DISCOUNT_FIXED
                                ? 'Amount Off (PHP)'
                                : 'Discount Percentage (%)')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(fn (Get $get): ?int => $get('discount_type') === Voucher::DISCOUNT_PERCENT ? 100 : null)
                            ->default(50)
                            ->visible(fn (Get $get): bool => $get('discount_type') !== Voucher::DISCOUNT_FREE)
                            ->required(fn (Get $get): bool => $get('discount_type') !== Voucher::DISCOUNT_FREE)
                            ->columnSpan(1),

                        Select::make('applies_to')
                            ->label('Applies To')
                            ->options([
                                Voucher::APPLIES_ALL => 'All Student Checkouts',
                                Voucher::APPLIES_COURSE_ACCESS => 'LSI Pro Lifetime Access',
                                Voucher::APPLIES_CERTIFICATE_RELEASE => 'Certificate Release',
                            ])
                            ->default(Voucher::APPLIES_ALL)
                            ->required()
                            ->columnSpan(1),

                        TextInput::make('max_uses')
                            ->label('Max Redemptions')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->nullable()
                            ->placeholder('Unlimited')
                            ->helperText('Leave blank for unlimited redemptions.')
                            ->columnSpan(1),

                        DateTimePicker::make('expires_at')
                            ->label('Expiration Date (PHT)')
                            ->timezone('Asia/Manila')
                            ->nullable()
                            ->native(false)
                            ->helperText('Leave blank if this code never expires.')
                            ->columnSpan(1),

                        Toggle::make('is_active')
                            ->label('Active & Redeemable')
                            ->default(true)
                            ->helperText('Turn off to close this voucher code immediately.')
                            ->columnSpan(1),
                    ]),
                ]),
        ]);
    }
}
