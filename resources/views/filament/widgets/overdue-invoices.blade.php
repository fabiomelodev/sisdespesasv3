<x-filament-widgets::widget>
    <x-filament::section heading="Faturas Vencidas em Aberto" icon="heroicon-o-exclamation-circle" icon-color="danger">
        <ul class="space-y-3">
            @foreach ($this::overdueInvoices() as $invoice)
                <li class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-gray-950 dark:text-white">
                            {{ $invoice->creditCard?->name }}
                        </p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ \App\Helpers\FormatCurrency::getFormatCurrency($invoice->totalExpenses) }}
                            · venceu em {{ $invoice->due_date->format('d/m/Y') }}
                            ({{ $invoice->due_date->startOfDay()->diffInDays(today()) }} dias de atraso)
                        </p>
                    </div>

                    <x-filament::button
                        size="sm"
                        color="success"
                        wire:click="markAsPaid({{ $invoice->id }})"
                        wire:confirm="Marcar esta fatura como paga? Todas as transações dela também serão marcadas como pagas."
                    >
                        Marcar como paga
                    </x-filament::button>
                </li>
            @endforeach
        </ul>
    </x-filament::section>
</x-filament-widgets::widget>
