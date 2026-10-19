<?php

namespace App\Filament\Resources\Transactions\Tables;

use App\Filament\Imports\NubankCreditImporter;
use App\Filament\Imports\NubankDebitImporter;
use App\Helpers\FormatCurrency;
use App\Models\Transaction;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ImportAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class TransactionsTable
{
    /**
     * Update direto no banco: a classificação não afeta fatura/parcelas,
     * então não precisa disparar os hooks do model. Só despesas são alteradas.
     */
    protected static function classify(Collection $records, string $necessity): void
    {
        $updated = Transaction::query()
            ->whereIn('id', $records->pluck('id'))
            ->where('type', Transaction::EXPENSE)
            ->update(['necessity' => $necessity]);

        $ignored = $records->count() - $updated;

        Notification::make()
            ->title($updated . ' ' . ($updated === 1 ? 'despesa classificada' : 'despesas classificadas'))
            ->body($ignored > 0 ? $ignored . ' sem alteração (rendas não são classificadas).' : null)
            ->success()
            ->send();
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->headerActions([
                ImportAction::make('importarDebitoNubank')
                    ->label('Importar Débito NuBank')
                    ->importer(NubankDebitImporter::class),
                ImportAction::make('importarCreditoNubank')
                    ->label('Importar Crédito NuBank')
                    ->importer(NubankCreditImporter::class),
            ])
            ->defaultSort('transaction_date', 'desc')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable(),
                TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        Transaction::EXPENSE => 'Despesa',
                        Transaction::INCOME => 'Renda',
                    })
                    ->color(fn(string $state): string => match ($state) {
                        Transaction::EXPENSE => 'danger',
                        Transaction::INCOME => 'success',
                    }),
                TextColumn::make('category.name')
                    ->label('Categoria'),
                TextColumn::make('account.name')
                    ->label('Conta Bancária'),
                TextColumn::make('payment_method')
                    ->label('Meio de Pagamento')
                    ->badge()
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        'debit' => 'Débito',
                        'credit' => 'Crédito',
                        'pix' => 'Pix'
                    }),
                TextColumn::make('amount')->label('Valor')
                    ->formatStateUsing(fn(string $state): string => FormatCurrency::getFormatCurrency($state)),
                TextColumn::make('transaction_date')->label('Data da Transação')->date('d/m/Y'),
                TextColumn::make('necessity')
                    ->label('Necessidade')
                    ->badge()
                    ->getStateUsing(fn(Transaction $record): ?string => $record->type === Transaction::EXPENSE
                        ? ($record->necessity ?? 'unclassified')
                        : null)
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        Transaction::NECESSARY => 'Necessário',
                        Transaction::AVOIDABLE => 'Evitável',
                        default => 'Não classificado',
                    })
                    ->color(fn(string $state): string => match ($state) {
                        Transaction::NECESSARY => 'success',
                        Transaction::AVOIDABLE => 'warning',
                        default => 'gray',
                    })
                    ->placeholder('—'),
                ToggleColumn::make('is_paid')->label('Pago'),
            ])
            ->filters([
                Filter::make('transaction_date')
                    ->columns(2)
                    ->schema([
                        DatePicker::make('start_date')
                            ->label('Data Inicial')
                            ->default(now()->startOfMonth()),
                        DatePicker::make('end_date')
                            ->label('Data Final')
                            ->default(now()->endOfMonth()),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['start_date'],
                                fn(Builder $query, $date): Builder => $query->whereDate('transaction_date', '>=', $date),
                            )
                            ->when(
                                $data['end_date'],
                                fn(Builder $query, $date): Builder => $query->whereDate('transaction_date', '<=', $date),
                            );
                    }),
                SelectFilter::make('type')
                    ->label('Tipo')
                    ->options([
                        Transaction::INCOME => 'Renda',
                        Transaction::EXPENSE => 'Despesa',
                    ]),
                SelectFilter::make('account_id')
                    ->label('Conta Bancária')
                    ->relationship('account', 'name'),
                SelectFilter::make('category_id')
                    ->label('Categoria')
                    ->relationship('category', 'name'),
                SelectFilter::make('payment_method')
                    ->label('Meio de Pagamento')
                    ->multiple()
                    ->options([
                        'debit' => 'Débito',
                        'credit' => 'Crédito',
                        'pix' => 'Pix',
                    ]),
                SelectFilter::make('necessity')
                    ->label('Necessidade')
                    ->options([
                        Transaction::NECESSARY => 'Necessário',
                        Transaction::AVOIDABLE => 'Evitável',
                        'unclassified' => 'Não classificado',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            null, '' => $query,
                            'unclassified' => $query->where('type', Transaction::EXPENSE)->whereNull('necessity'),
                            default => $query->where('necessity', $data['value']),
                        };
                    }),
                SelectFilter::make('is_paid')
                    ->label('Pago')
                    ->options([
                        0 => 'Pendente',
                        1 => 'Pago'
                    ]),
                TernaryFilter::make('is_recurring')
                    ->label('Recorrente')
                    ->attribute('recurring_transaction_id')
                    ->nullable()
                    ->trueLabel('Recorrentes')
                    ->falseLabel('Não recorrentes')
                    ->placeholder('Todas')
                    ->default(false),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton(),
                DeleteAction::make()
                    ->iconButton()
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('markNecessary')
                        ->label('Marcar como necessário')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->action(fn(Collection $records) => static::classify($records, Transaction::NECESSARY))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('markAvoidable')
                        ->label('Marcar como evitável')
                        ->icon(Heroicon::OutlinedExclamationTriangle)
                        ->color('warning')
                        ->action(fn(Collection $records) => static::classify($records, Transaction::AVOIDABLE))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
