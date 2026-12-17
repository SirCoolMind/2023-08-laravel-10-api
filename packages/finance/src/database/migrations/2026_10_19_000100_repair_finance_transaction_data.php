<?php

use HafizRuslan\Finance\app\Support\AccountBalance;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class() extends Migration
{
    public function up(): void
    {
        $orphans = DB::table('money_transactions')
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', 0))
            ->whereExists(fn ($query) => $query->from('money_accounts')->whereColumn('money_accounts.id', 'money_transactions.money_account_id'))
            ->update([
                'user_id' => DB::raw('(SELECT money_accounts.user_id FROM money_accounts WHERE money_accounts.id = money_transactions.money_account_id)'),
            ]);

        $legs = DB::table('money_transactions')
            ->join('money_transfers', 'money_transfers.id', '=', 'money_transactions.money_transfer_id')
            ->whereColumn('money_transactions.transaction_date', '!=', 'money_transfers.transaction_date')
            ->select('money_transactions.id', 'money_transfers.transaction_date', 'money_transactions.transaction_date as old_date')
            ->get();

        foreach ($legs as $leg) {
            DB::table('money_transactions')->where('id', $leg->id)->update(['transaction_date' => $leg->transaction_date]);
        }

        if ($legs->isNotEmpty() || $orphans > 0) {
            $earliest = DB::table('money_transactions')->min('transaction_date');

            if ($earliest) {
                AccountBalance::rebuildAll(substr((string) $earliest, 0, 10));
            }
        }
    }

    public function down(): void
    {
        // Data repair only; nothing to undo.
    }
};
