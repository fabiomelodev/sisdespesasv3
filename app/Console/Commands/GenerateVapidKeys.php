<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

class GenerateVapidKeys extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:generate-vapid-keys';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Gera um par de chaves VAPID para as notificações push';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();

        $this->line('Adicione ao .env (não regenere depois: trocar as chaves invalida as inscrições existentes):');
        $this->newLine();
        $this->line('VAPID_PUBLIC_KEY=' . $keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY=' . $keys['privateKey']);

        return Command::SUCCESS;
    }
}
