<?php

namespace App\Console\Commands;

use App\Helpers\FormatCurrency;
use App\Helpers\WebPushNotifier;
use App\Models\Invoice;
use App\Models\PushSubscription;
use App\Models\Transaction;
use Illuminate\Console\Command;

class SendOverdueNotifications extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:send-overdue-notifications {--dry-run : Mostra a mensagem sem enviar}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Envia push com o resumo de faturas vencidas e contas recorrentes em atraso';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $invoices = Invoice::overdue();
        $recurring = Transaction::overdueRecurring()->get();

        if ($invoices->isEmpty() && $recurring->isEmpty()) {
            $this->info('Nada vencido: nenhuma notificação enviada.');

            return Command::SUCCESS;
        }

        $parts = [];

        if ($invoices->isNotEmpty()) {
            $count = $invoices->count();
            $parts[] = $count . ($count === 1 ? ' fatura vencida' : ' faturas vencidas')
                . ' (' . FormatCurrency::getFormatCurrency($invoices->sum('totalExpenses')) . ')';
        }

        if ($recurring->isNotEmpty()) {
            $count = $recurring->count();
            $parts[] = $count . ($count === 1 ? ' conta recorrente em atraso' : ' contas recorrentes em atraso')
                . ' (' . FormatCurrency::getFormatCurrency($recurring->sum('amount')) . ')';
        }

        $title = 'Contas vencidas';
        $body = implode(' e ', $parts);

        $this->line("{$title}: {$body}");

        if ($this->option('dry-run')) {
            $this->line('Dispositivos inscritos: ' . PushSubscription::count() . ' (simulação, nada enviado).');

            return Command::SUCCESS;
        }

        if (! WebPushNotifier::isConfigured()) {
            $this->error('Chaves VAPID não configuradas. Rode php artisan app:generate-vapid-keys e adicione ao .env.');

            return Command::FAILURE;
        }

        if (PushSubscription::count() === 0) {
            $this->warn('Nenhum dispositivo inscrito para receber a notificação.');

            return Command::SUCCESS;
        }

        $result = WebPushNotifier::sendToAll($title, $body, url('admin'), 'overdue-digest');

        $this->info("{$result['sent']} enviada(s), {$result['removed']} inscrição(ões) expirada(s) removida(s), {$result['failed']} falha(s).");

        return $result['failed'] > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
