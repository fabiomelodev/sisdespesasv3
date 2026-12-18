<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use Illuminate\Console\Command;

class CheckInvoices extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:check-invoices {--all : Inclui também as faturas já pagas}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Confere se fechamento e vencimento das faturas batem com a configuração atual do cartão';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $invoices = Invoice::query()
            ->with('creditCard')
            ->when(! $this->option('all'), fn($query) => $query->where('is_paid', false))
            ->orderBy('credit_card_id')
            ->orderBy('reference_month')
            ->get();

        $rows = [];

        foreach ($invoices as $invoice) {
            $creditCard = $invoice->creditCard;

            if (! $creditCard) {
                $rows[] = [$invoice->id, '(cartão removido)', '—', '—', '—', '—', '—'];

                continue;
            }

            // O fechamento esperado é o do ciclo em que a data de referência
            // salva cai; se ela já for um fechamento válido, devolve a mesma data.
            $expectedClosing = Invoice::closingDateForTransaction($invoice->reference_month->copy(), $creditCard);
            $expectedDue = Invoice::dueDateForClosing($expectedClosing, $creditCard);

            // A fatura é localizada por mês/ano do fechamento, então uma
            // transação em outro ciclo estaria na fatura errada.
            $misplaced = $invoice->transactions()
                ->pluck('transaction_date')
                ->filter(function ($date) use ($creditCard, $expectedClosing): bool {
                    $closing = Invoice::closingDateForTransaction($date->copy(), $creditCard);

                    return $closing->format('Y-m') !== $expectedClosing->format('Y-m');
                })
                ->count();

            $closingDiffers = ! $invoice->reference_month->isSameDay($expectedClosing);
            $dueDiffers = ! $invoice->due_date->isSameDay($expectedDue);

            if (! $closingDiffers && ! $dueDiffers && $misplaced === 0) {
                continue;
            }

            $rows[] = [
                $invoice->id,
                $creditCard->name,
                $invoice->reference_month->format('d/m/Y'),
                $closingDiffers ? $expectedClosing->format('d/m/Y') : 'ok',
                $invoice->due_date->format('d/m/Y'),
                $dueDiffers ? $expectedDue->format('d/m/Y') : 'ok',
                $misplaced > 0 ? $misplaced : 'ok',
            ];
        }

        if (empty($rows)) {
            $this->info("{$invoices->count()} fatura(s) conferida(s): tudo certo.");

            return Command::SUCCESS;
        }

        $this->table(
            ['Fatura', 'Cartão', 'Fechamento salvo', 'Fechamento esperado', 'Vencimento salvo', 'Vencimento esperado', 'Transações fora do ciclo'],
            $rows,
        );

        $this->warn(count($rows) . ' de ' . $invoices->count() . ' fatura(s) com divergência. Nada foi alterado.');

        return Command::FAILURE;
    }
}
