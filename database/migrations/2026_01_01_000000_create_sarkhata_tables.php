<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** All money columns are paisa; quantities are pieces (packs) or grams (loose). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('mobile', 20)->unique();
            $t->string('email', 150)->nullable();
            $t->string('password');
            $t->string('role', 10)->default('seller');
            $t->boolean('active')->default(true);
            $t->text('permissions')->nullable();
            $t->bigInteger('max_discount')->default(0);
            $t->boolean('must_change_password')->default(false);
            $t->string('photo')->nullable();
            $t->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $t) {
            $t->id();
            $t->morphs('tokenable');
            $t->text('name');
            $t->string('token', 64)->unique();
            $t->text('abilities')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable()->index();
            $t->timestamps();
        });

        Schema::create('cache', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->mediumText('value');
            $t->integer('expiration')->index();
        });
        Schema::create('cache_locks', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->string('owner');
            $t->integer('expiration')->index();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 60)->primary();
            $t->text('value')->nullable();
        });

        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('address')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('user_warehouse', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->primary(['user_id', 'warehouse_id']);
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('brand', 100)->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('variants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained();
            $t->string('label', 60);
            $t->string('kind', 5); // pack | loose
            $t->unsignedInteger('weight_g'); // grams per piece; 1000 for loose (priced per kg)
            $t->bigInteger('sale_price')->default(0);
            $t->bigInteger('wholesale_price')->default(0);
            $t->decimal('avg_cost', 18, 4)->default(0); // paisa per piece or per kg
            $t->bigInteger('low_stock')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('stocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('variant_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->bigInteger('qty')->default(0);
            $t->unique(['variant_id', 'warehouse_id']);
        });
        Schema::create('stock_moves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('variant_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->bigInteger('qty');
            $t->bigInteger('cost')->default(0); // signed value of this movement
            $t->string('type', 20);
            $t->string('ref_type', 20);
            $t->unsignedBigInteger('ref_id');
            $t->date('date');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
            $t->index(['ref_type', 'ref_id']);
            $t->index(['variant_id', 'date']);
        });

        Schema::create('parties', function (Blueprint $t) {
            $t->id();
            $t->string('type', 10); // customer | supplier
            $t->string('name', 120);
            $t->string('mobile', 20)->nullable()->index();
            $t->string('address')->nullable();
            $t->bigInteger('balance')->default(0); // customer: owes us; supplier: we owe
            $t->bigInteger('credit_limit')->default(0); // 0 = no limit
            $t->date('promise_date')->nullable();
            $t->boolean('sms_enabled')->default(true);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('party_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('party_id')->constrained();
            $t->date('date');
            $t->bigInteger('amount'); // + raises balance
            $t->string('type', 20);
            $t->string('ref_type', 20);
            $t->unsignedBigInteger('ref_id');
            $t->string('note')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
            $t->index(['ref_type', 'ref_id']);
            $t->index(['party_id', 'date']);
        });

        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('type', 10); // cash | bkash | nagad | bank
            $t->bigInteger('balance')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('account_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained();
            $t->date('date');
            $t->bigInteger('amount');
            $t->string('type', 20);
            $t->string('ref_type', 20);
            $t->unsignedBigInteger('ref_id');
            $t->string('note')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
            $t->index(['ref_type', 'ref_id']);
            $t->index(['account_id', 'date']);
        });

        Schema::create('sales', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('party_id')->nullable()->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->date('date')->index();
            $t->bigInteger('subtotal');
            $t->bigInteger('discount')->default(0);
            $t->bigInteger('extra')->default(0);
            $t->bigInteger('total');
            $t->bigInteger('paid');
            $t->bigInteger('cost');
            $t->string('status', 8)->default('active');
            $t->string('void_reason')->nullable();
            $t->string('note')->nullable();
            $t->timestamps();
        });
        Schema::create('sale_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained();
            $t->foreignId('variant_id')->constrained();
            $t->bigInteger('qty');
            $t->bigInteger('price');
            $t->bigInteger('total');
            $t->bigInteger('cost');
            $t->bigInteger('returned_qty')->default(0);
        });
        Schema::create('sale_returns', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('sale_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->date('date')->index();
            $t->bigInteger('total');
            $t->bigInteger('refund')->default(0); // cash paid back; the rest lowers the customer's due
            $t->bigInteger('cost'); // value put back into stock (0 when damaged)
            $t->boolean('damaged')->default(false);
            $t->string('note')->nullable();
            $t->timestamps();
        });
        Schema::create('sale_return_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_return_id')->constrained();
            $t->foreignId('sale_item_id')->constrained();
            $t->bigInteger('qty');
            $t->bigInteger('total');
        });
        Schema::create('held_carts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->string('label', 100);
            $t->text('data');
            $t->timestamps();
        });

        Schema::create('purchases', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('invoice_no', 60)->nullable();
            $t->foreignId('party_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->date('date')->index();
            $t->bigInteger('subtotal');
            $t->bigInteger('transport')->default(0);
            $t->bigInteger('labour')->default(0);
            $t->bigInteger('discount')->default(0);
            $t->bigInteger('total'); // payable to supplier
            $t->bigInteger('paid')->default(0);
            $t->string('attachment')->nullable();
            $t->string('status', 8)->default('active');
            $t->string('void_reason')->nullable();
            $t->string('note')->nullable();
            $t->timestamps();
        });
        Schema::create('purchase_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained();
            $t->foreignId('variant_id')->constrained();
            $t->bigInteger('qty');
            $t->bigInteger('price');
            $t->bigInteger('total');
            $t->bigInteger('landed'); // total plus share of transport/labour less discount
            $t->bigInteger('returned_qty')->default(0);
        });
        Schema::create('purchase_returns', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('purchase_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->date('date')->index();
            $t->bigInteger('total');
            $t->bigInteger('refund')->default(0);
            $t->string('note')->nullable();
            $t->timestamps();
        });

        // Money that is not part of a sale or purchase bill
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('party_id')->constrained();
            $t->foreignId('account_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->date('date')->index();
            $t->bigInteger('amount');
            $t->string('note')->nullable();
            $t->string('status', 8)->default('active');
            $t->string('void_reason')->nullable();
            $t->timestamps();
        });
        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('category', 60);
            $t->foreignId('account_id')->constrained();
            $t->foreignId('warehouse_id')->nullable()->constrained();
            $t->foreignId('user_id')->constrained();
            $t->date('date')->index();
            $t->bigInteger('amount');
            $t->string('note')->nullable();
            $t->string('attachment')->nullable();
            $t->string('status', 8)->default('active');
            $t->string('void_reason')->nullable();
            $t->timestamps();
        });
        Schema::create('money_moves', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('type', 10); // transfer | deposit | withdraw
            $t->unsignedBigInteger('from_account_id')->nullable();
            $t->unsignedBigInteger('to_account_id')->nullable();
            $t->foreignId('user_id')->constrained();
            $t->date('date')->index();
            $t->bigInteger('amount');
            $t->string('note')->nullable();
            $t->string('status', 8)->default('active');
            $t->string('void_reason')->nullable();
            $t->timestamps();
        });
        Schema::create('day_closings', function (Blueprint $t) {
            $t->id();
            $t->date('date');
            $t->foreignId('account_id')->constrained();
            $t->bigInteger('system_amount');
            $t->bigInteger('counted');
            $t->string('note')->nullable();
            $t->foreignId('user_id')->constrained();
            $t->timestamps();
            $t->unique(['date', 'account_id']);
        });

        Schema::create('transfers', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->unsignedBigInteger('from_warehouse_id');
            $t->unsignedBigInteger('to_warehouse_id');
            $t->foreignId('user_id')->constrained();
            $t->date('date')->index();
            $t->date('received_date')->nullable();
            $t->string('status', 10)->default('sent'); // sent | received | cancelled
            $t->string('note')->nullable();
            $t->timestamps();
        });
        Schema::create('transfer_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('transfer_id')->constrained();
            $t->foreignId('variant_id')->constrained();
            $t->bigInteger('qty');
            $t->bigInteger('received_qty')->nullable();
            $t->bigInteger('cost');
        });
        Schema::create('stock_ops', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('type', 10); // repack | adjust | opening
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->date('date')->index();
            $t->string('summary');
            $t->string('note')->nullable();
            $t->timestamps();
        });

        Schema::create('sms_logs', function (Blueprint $t) {
            $t->id();
            $t->string('mobile', 20);
            $t->unsignedBigInteger('party_id')->nullable();
            $t->string('event', 30);
            $t->text('message');
            $t->string('status', 8)->default('queued'); // queued | sending | sent | failed
            $t->string('response')->nullable();
            $t->timestamps();
            $t->index(['status', 'id']);
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action', 40);
            $t->string('subject', 150)->nullable();
            $t->text('detail')->nullable();
            $t->timestamps();
            $t->index('created_at');
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'sms_logs', 'stock_ops', 'transfer_items', 'transfers', 'day_closings', 'money_moves',
            'expenses', 'payments', 'purchase_returns', 'purchase_items', 'purchases', 'held_carts', 'sale_return_items',
            'sale_returns', 'sale_items', 'sales', 'account_entries', 'accounts', 'party_entries', 'parties',
            'stock_moves', 'stocks', 'variants', 'products', 'user_warehouse', 'warehouses', 'settings', 'cache_locks',
            'cache', 'personal_access_tokens', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
