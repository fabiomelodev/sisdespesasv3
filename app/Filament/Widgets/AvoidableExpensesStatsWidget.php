<?php

namespace App\Filament\Widgets;

use App\Helpers\FormatCurrency;
use App\Models\Transaction;
use Carbon\Carbon;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

class AvoidableExpensesStatsWidget extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int|array|null
    {
        return 4;
    }

    protected function getStats(): array
    {
        $start = filled($this->pageFilters['startDate'] ?? null)
            ? Carbon::parse($this->pageFilters['startDate'])->startOfDay()
            : Carbon::now()->startOfMonth();

        $end = filled($this->pageFilters['endDate'] ?? null)
            ? Carbon::parse($this->pageFilters['endDate'])->endOfDay()
            : Carbon::now()->endOfMonth();

        // Período anterior: mesmo intervalo deslocado um mês para trás
        // (mantendo "mês cheio" quando o fim é o último dia do mês).
        $previousStart = $start->copy()->subMonthNoOverflow();
        $previousEnd = $end->isSameDay($end->copy()->endOfMonth())
            ? $end->copy()->subMonthNoOverflow()->endOfMonth()
            : $end->copy()->subMonthNoOverflow();

        $expenses = fn(Carbon $from, Carbon $to): Builder => Transaction::query()
            ->isExpense()
            ->whereDate('transaction_date', '>=', $from)
            ->whereDate('transaction_date', '<=', $to);

        $totalExpenses = (float) $expenses($start, $end)->sum('amount');

        $avoidable = (float) $expenses($start, $end)
            ->where('necessity', Transaction::AVOIDABLE)
            ->sum('amount');

        $previousAvoidable = (float) $expenses($previousStart, $previousEnd)
            ->where('necessity', Transaction::AVOIDABLE)
            ->sum('amount');

        $pending = $expenses($start, $end)->whereNull('necessity')->count();

        $percentage = $totalExpenses > 0 ? ($avoidable / $totalExpenses) * 100 : 0;

        $trendIcon = match (true) {
            $avoidable > $previousAvoidable => 'heroicon-m-arrow-trending-up',
            $avoidable < $previousAvoidable => 'heroicon-m-arrow-trending-down',
            default => null,
        };

        $trendColor = match (true) {
            $avoidable > $previousAvoidable => 'danger',
            $avoidable < $previousAvoidable => 'success',
            default => 'gray',
        };

        return [
            Stat::make('Gastos Evitáveis', FormatCurrency::getFormatCurrency($avoidable))
                ->description(
                    number_format($percentage, 1, ',', '.') . '% das despesas · período anterior: '
                    . FormatCurrency::getFormatCurrency($previousAvoidable)
                )
                ->descriptionIcon($trendIcon)
                ->color($trendColor)
                ->columnSpan(2),

            Stat::make('Despesas sem Classificação', $pending)
                ->description($pending > 0
                    ? 'Classifique para a análise ficar completa'
                    : 'Tudo classificado neste período')
                ->color($pending > 0 ? 'warning' : 'success')
                ->columnSpan(2),
        ];
    }
}
