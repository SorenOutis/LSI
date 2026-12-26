<?php

namespace App\Filament\Resources\Vouchers\RelationManagers;

use App\Models\Voucher;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RedemptionsRelationManager extends RelationManager
{
    protected static string $relationship = 'redemptions';

    protected static ?string $title = 'Student Redemptions';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['user:id,name,email', 'paymentTransaction:id,reference']))
            ->columns([
                TextColumn::make('user.name')
                    ->label('Student')
                    ->searchable()
                    ->weight('semibold'),

                TextColumn::make('user.email')
                    ->label('Email')
                    ->searchable()
                    ->copyable()
                    ->copyMessage('Email copied'),

                TextColumn::make('purpose')
                    ->label('Applied To')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        Voucher::APPLIES_CERTIFICATE_RELEASE => 'Certificate Release',
                        default => 'LSI Pro Lifetime',
                    })
                    ->color(fn (string $state): string => $state === Voucher::APPLIES_CERTIFICATE_RELEASE ? 'info' : 'warning'),

                TextColumn::make('discount_amount_centavos')
                    ->label('Discount')
                    ->formatStateUsing(fn ($state): string => '-₱'.number_format((int) round(((int) $state) / 100))),

                TextColumn::make('final_amount_centavos')
                    ->label('Paid')
                    ->formatStateUsing(fn ($state): string => '₱'.number_format((int) round(((int) $state) / 100))),

                TextColumn::make('paymentTransaction.reference')
                    ->label('Reference')
                    ->fontFamily('mono')
                    ->placeholder('—')
                    ->copyable(),

                TextColumn::make('redeemed_at')
                    ->label('Redeemed (PHT)')
                    ->timezone('Asia/Manila')
                    ->dateTime('M j, Y g:i A')
                    ->sortable(),
            ])
            ->defaultSort('redeemed_at', 'desc')
            ->emptyStateHeading('No redemptions yet')
            ->emptyStateDescription('Students who redeem this voucher code will appear here with their email, savings, and transaction reference.');
    }
}
