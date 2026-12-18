<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Dashboard;
use App\Models\Invoice;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

class OverdueInvoicesWidget extends Widget
{
    protected string $view = 'filament.widgets.overdue-invoices';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return static::overdueInvoices()->isNotEmpty();
    }

    /**
     * Faturas não pagas com vencimento anterior a hoje e com despesas.
     * Independe do filtro de período do dashboard.
     */
    public static function overdueInvoices(): Collection
    {
        return Invoice::query()
            ->with('creditCard')
            ->select('invoices.*')
            ->selectSub(function ($query) {
                $query->from('transactions')
                    ->selectRaw('COALESCE(SUM(amount), 0)')
                    ->whereColumn('transactions.invoice_id', 'invoices.id')
                    ->where('type', 'expense');
            }, 'totalExpenses')
            ->where('is_paid', false)
            ->whereDate('due_date', '<', Carbon::today())
            ->having('totalExpenses', '>', 0)
            ->orderBy('due_date')
            ->get();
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
