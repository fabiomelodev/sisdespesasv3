<?php

namespace App\Console\Commands;

use App\Models\CreditCard;
use App\Models\Invoice;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CheckInvoices extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:check-invoices
        {--all : Inclui também as faturas já pagas}
        {--card= : Restringe a conferência a um cartão (id)}
        {--fix : Corrige fechamento e vencimento das faturas divergentes}
        {--force : Aplica o --fix sem pedir confirmação}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Confere (e opcionalmente corrige) fechamento e vencimento das faturas conforme a regra atual do cartão';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $invoices = Invoice::query()
            ->with('creditCard')
            ->when(! $this->option('all'), fn($query) => $query->where('is_paid', false))
            ->when($this->option('card'), fn($query, $card) => $query->where('credit_card_id', $card))
            ->orderBy('credit_card_id')
            ->orderBy('reference_month')
            ->get();

        $findings = $invoices->map(fn(Invoice $invoice): ?array => $this->inspect($invoice))->filter()->values();

        if ($findings->isEmpty()) {
            $this->info("{$invoices->count()} fatura(s) conferida(s): tudo certo.");

            return Command::SUCCESS;
        }

        $this->renderTable($findings->all());

        $this->warn($findings->count() . ' de ' . $invoices->count() . ' fatura(s) com divergência.');

        if (! $this->option('fix')) {
            $this->line('Nada foi alterado. Use --fix para corrigir fechamento e vencimento.');

            return Command::FAILURE;
        }

        return $this->fix($findings->all());
    }

    /**
     * Compara a fatura com o que a regra atual do cartão calcularia.
     * Retorna null quando está tudo certo.
     */
    protected function inspect(Invoice $invoice): ?array
    {
        $creditCard = $invoice->creditCard;

        if (! $creditCard) {
            return ['invoice' => $invoice, 'creditCard' => null];
        }

        $transactionDates = $invoice->transactions()->orderBy('transaction_date')->pluck('transaction_date');

        $expectedClosing = $this->expectedClosing($invoice, $creditCard, $transactionDates);
        $expectedDue = Invoice::dueDateForClosing($expectedClosing, $creditCard);

        // A fatura é localizada por mês/ano do fechamento, então uma
        // transação em outro ciclo estaria na fatura errada.
        $misplaced = $transactionDates
            ->filter(fn($date): bool => Invoice::closingDateForTransaction($date->copy(), $creditCard)->format('Y-m') !== $expectedClosing->format('Y-m'))
            ->count();

        $closingDiffers = ! $invoice->reference_month->isSameDay($expectedClosing);
        $dueDiffers = ! $invoice->due_date->isSameDay($expectedDue);

        if (! $closingDiffers && ! $dueDiffers && $misplaced === 0) {
            return null;
        }

        return compact('invoice', 'creditCard', 'expectedClosing', 'expectedDue', 'closingDiffers', 'dueDiffers', 'misplaced');
    }

    /**
     * Ciclo esperado da fatura: o que concentra a maioria das suas transações
     * (em empate, o mais antigo). Fatura vazia usa o ciclo da data de
     * referência salva.
     */
    protected function expectedClosing(Invoice $invoice, CreditCard $creditCard, $transactionDates): Carbon
    {
        if ($transactionDates->isEmpty()) {
            return Invoice::closingDateForTransaction($invoice->reference_month->copy(), $creditCard);
        }

        return $transactionDates
            ->map(fn($date): Carbon => Invoice::closingDateForTransaction($date->copy(), $creditCard))
            ->groupBy(fn(Carbon $closing): string => $closing->format('Y-m-d'))
            ->sortByDesc(fn($group): int => $group->count())
            ->first()
            ->first();
    }

    protected function renderTable(array $findings): void
    {
        $rows = array_map(function (array $finding): array {
            if ($finding['creditCard'] === null) {
                return [$finding['invoice']->id, '(cartão removido)', '—', '—', '—', '—', '—'];
            }

            return [
                $finding['invoice']->id,
                $finding['creditCard']->name,
                $finding['invoice']->reference_month->format('d/m/Y'),
                $finding['closingDiffers'] ? $finding['expectedClosing']->format('d/m/Y') : 'ok',
                $finding['invoice']->due_date->format('d/m/Y'),
                $finding['dueDiffers'] ? $finding['expectedDue']->format('d/m/Y') : 'ok',
                $finding['misplaced'] > 0 ? $finding['misplaced'] : 'ok',
            ];
        }, $findings);

        $this->table(
            ['Fatura', 'Cartão', 'Fechamento salvo', 'Fechamento esperado', 'Vencimento salvo', 'Vencimento esperado', 'Transações fora do ciclo'],
            $rows,
        );
    }

    /**
     * Corrige só as datas da fatura; as transações não são movidas.
     */
    protected function fix(array $findings): int
    {
        $fixable = array_filter($findings, fn(array $f): bool => $f['creditCard'] !== null && ($f['closingDiffers'] || $f['dueDiffers']));

        if (empty($fixable)) {
            $this->line('Nenhuma data de fatura a corrigir; as divergências restantes são de transações fora do ciclo (não movidas).');

            return Command::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Corrigir fechamento e vencimento de ' . count($fixable) . ' fatura(s)? As transações não serão movidas.')) {
            $this->line('Cancelado. Nada foi alterado.');

            return Command::FAILURE;
        }

        $fixed = 0;
        $skipped = 0;

        foreach ($fixable as $finding) {
            /** @var Invoice $invoice */
            $invoice = $finding['invoice'];
            $closing = $finding['expectedClosing'];

            // Outra fatura do mesmo cartão já ocupa esse mês de fechamento.
            $conflict = Invoice::query()
                ->where('credit_card_id', $invoice->credit_card_id)
                ->where('id', '!=', $invoice->id)
                ->whereMonth('reference_month', $closing->month)
                ->whereYear('reference_month', $closing->year)
                ->first();

            if ($conflict) {
                $this->warn("Fatura #{$invoice->id} ignorada: a fatura #{$conflict->id} já usa o fechamento de " . $closing->format('m/Y') . '.');
                $skipped++;

                continue;
            }

            // Sem eventos: o hook de atualização da fatura reescreve o is_paid
            // de todas as transações, o que não tem relação com corrigir datas.
            Invoice::withoutEvents(fn() => $invoice->update([
                'reference_month' => $closing,
                'due_date' => $finding['expectedDue'],
            ]));

            $this->line("Fatura #{$invoice->id} corrigida: fechamento " . $closing->format('d/m/Y') . ', vencimento ' . $finding['expectedDue']->format('d/m/Y') . '.');
            $fixed++;
        }

        $this->info("{$fixed} fatura(s) corrigida(s), {$skipped} ignorada(s).");

        return $skipped > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
