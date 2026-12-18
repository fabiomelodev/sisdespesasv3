<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Dashboard;
use App\Models\Invoice;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Collection;

class OverdueInvoicesWidget extends Widget
{
    protected string $view = 'filament.widgets.overdue-invoices';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return static::overdueInvoices()->isNotEmpty();
    }

    /**
     * Independe do filtro de período do dashboard.
     */
    public static function overdueInvoices(): Collection
    {
        return Invoice::overdue();
    }

    public function markAsPaid(int $invoiceId): void
    {
        $invoice = Invoice::find($invoiceId);

        if (! $invoice || $invoice->is_paid) {
            return;
        }

        $invoice->update(['is_paid' => true]);

        Notification::make()
            ->title('Fatura marcada como paga')
            ->body(($invoice->creditCard?->name ?? 'Fatura') . ' — vencimento ' . $invoice->due_date->format('d/m/Y'))
            ->success()
            ->send();

        // Recarrega o dashboard para os demais widgets (limite, faturas) refletirem a mudança.
        $this->redirect(Dashboard::getUrl());
    }
}
