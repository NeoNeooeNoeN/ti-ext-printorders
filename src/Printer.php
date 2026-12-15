<?php
namespace PrintOrders\NetworkPrinting;
use Igniter\Cart\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
class Printer {
 const TABLE='printorders_jobs';

 static function install(): void
 {
    if (!Schema::hasTable(self::TABLE)) {
        Schema::create(self::TABLE, function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('order_id');
            $t->string('dedup')->unique();
            $t->string('state')->default('pending');
            $t->unsignedInteger('attempts')->default(0);
            $t->text('error')->nullable();
            $t->timestamp('printed_at')->nullable();
            $t->timestamp('status_due_at')->nullable();
            $t->timestamp('status_done_at')->nullable();
            $t->timestamps();

            $t->index(['state', 'status_due_at']);
            $t->index('order_id');
        });
    }

    foreach ([
        'printed_at',
        'status_due_at',
        'status_done_at'
    ] as $column) {
        if (!Schema::hasColumn(self::TABLE, $column)) {
            Schema::table(
                self::TABLE,
                function (Blueprint $t) use ($column) {
                    $t->timestamp($column)->nullable();
                }
            );
        }
    }

    foreach ([
        'next_attempt_at',
        'claimed_at',
        'status_retry_at',
    ] as $column) {
        if (!Schema::hasColumn(self::TABLE, $column)) {
            Schema::table(self::TABLE,
                function (Blueprint $t) use ($column) {
                    $t->timestamp($column)->nullable();
                }
            );
        }
    }

    if (!Schema::hasColumn(self::TABLE, 'claim_token')) {
        Schema::table(self::TABLE, function (Blueprint $t) {
            $t->string('claim_token', 64)->nullable();
        });
    }

    if (!Schema::hasColumn(self::TABLE, 'status_attempts')) {
        Schema::table(self::TABLE, function (Blueprint $t) {
            $t->unsignedInteger('status_attempts')->default(0);
        });
    }

    // v0.6: who resolved an uncertain job by hand, and when.
    if (!Schema::hasColumn(self::TABLE, 'resolved_at')) {
        Schema::table(self::TABLE, function (Blueprint $t) {
            $t->timestamp('resolved_at')->nullable();
        });
    }
    if (!Schema::hasColumn(self::TABLE, 'resolved_by')) {
        Schema::table(self::TABLE, function (Blueprint $t) {
            $t->unsignedBigInteger('resolved_by')->nullable();
        });
    }
}

 static function enqueue(Order $o,bool $manual=false): void {
  if (!$o->isCollectionType()) throw new \RuntimeException('Keine Abholbestellung');
  DB::table(self::TABLE)->insertOrIgnore(['order_id'=>$o->getKey(),'dedup'=>$manual?'manual-'.bin2hex(random_bytes(16)):'auto-'.$o->getKey(),'state'=>'pending','created_at'=>now(),'updated_at'=>now()]);
 }
 static function clean($s): string {return preg_replace('/[\x00-\x1F\x7F]/u',' ',(string)$s) ?? '';}

 static function money($amount): string
 {
    return number_format((float)$amount, 2, ',', '.') . ' €';
 }

 static function priceLine(string $label, $amount): string
 {
    $price = self::money($amount);
    $space = 42 - mb_strlen($label) - mb_strlen($price);

    if ($space < 1) {
        return $label."\n".str_pad(
            '', max(0, 42-mb_strlen($price))
        ).$price."\n";
    }

    return $label.str_repeat(' ', $space).$price."\n";
 }

 static function receipt(Order $o): string
 {
    $center = "\x1ba\x01";
    $left = "\x1ba\x00";
    $bold = "\x1bE\x01";
    $normal = "\x1bE\x00";
    $large = "\x1d!\x11";
    $standard = "\x1d!\x00";
    $reverse = "\x1dB\x01";
    $reverseOff = "\x1dB\x00";

    $line = str_repeat('-', 42)."\n";

    $s = $center.$bold;
    $s .= self::clean(Configuration::get("restaurant_name", "RESTAURANT"))."\n";
    $s .= $normal."ONLINE-ABHOLUNG\n\n";

    $s .= $large.$bold;
    $s .= "BESTELLUNG #".$o->getKey()."\n";
    $s .= $standard.$normal."\n";

    $s .= $reverse."       ABHOLZEIT       ".$reverseOff."\n";
    $s .= $large.$bold;

    if ($o->order_time_is_asap) {
        $s .= "SO SCHNELL WIE\nMÖGLICH\n";
    } else {
        $s .= $o->order_datetime->format('H:i')." UHR\n";
    }

    $s .= $standard.$normal;
    $s .= $o->order_datetime->format('d.m.Y')."\n\n";
    $s .= $left.$line;

    $count = 0;

    foreach ($o->getOrderMenusWithOptions() as $m) {
        $qty = (int)$m->quantity;
        $count += $qty;

        $s .= $bold.$qty."x ".self::clean($m->name);
        $s .= $normal."\n";

        $s .= self::priceLine(
            $qty." x ".self::money($m->price),
            $qty * $m->price
        );

        foreach ($m->menu_options as $group => $options) {
            foreach ($options as $v) {
                $optionQty = $qty * (int)$v->quantity;

                $chargedQty = $qty * max(
                    0,
                    (int)$v->quantity - (int)$v->free_qty
                );

                $optionTotal = $chargedQty
                    * (float)$v->order_option_price;

                $s .= "  ".$optionQty."x ";
                $s .= self::clean($v->order_option_name)."\n";

                if ($optionTotal != 0) {
                    $s .= self::priceLine(
                        "  ".$chargedQty." x ".
                        self::money($v->order_option_price),
                        $optionTotal
                    );
                }
            }
        }

        if ($m->comment) {
            $s .= $bold."  ! ARTIKELHINWEIS !\n";
            $s .= self::clean($m->comment)."\n".$normal;
        }

        $s .= $bold.self::priceLine(
            "Positionssumme",
            $m->subtotal
        ).$normal;

        $s .= $line;
    }

    if ($o->comment) {
        $s .= "\n".$bold.$reverse;
        $s .= " ACHTUNG - SONDERWUNSCH ";
        $s .= $reverseOff."\n";
        $s .= self::clean($o->comment)."\n";
        $s .= $normal.$line;
    }

    $s .= "Artikelanzahl: ".$count."\n";

    foreach ($o->getOrderTotals() as $total) {
        if ($total->is_summable) {
            $s .= self::priceLine(
                self::clean($total->title),
                $total->value
            );
        }
    }

    $s .= $line;
    $s .= $center.$bold.$large;
    $s .= "GESAMT\n";
    $s .= self::money($o->order_total)."\n";
    $s .= $standard.$normal."\n";

    $s .= self::clean(
        $o->payment_method->name ?? $o->payment
    )."\n";

    $s .= $left.$line;
    $s .= $center;
    $s .= "Vielen Dank für Ihre Bestellung!\n\n";
    $s .= "KÜCHENBON - KEIN KASSENBELEG\n";
    $s .= $left;

    return $s;
 }

 static function send(string $text, callable $connected): void {
  $host = Configuration::host();
  $port = Configuration::port();

  $encoded = iconv('UTF-8', 'CP858//TRANSLIT', $text);

  if ($encoded === false) {
      throw new \RuntimeException('Receipt encoding failed');
  }

  $data = "\x1b@\x1bt\x13".$encoded."\n\n\n\x1dV\x00";

  $fp=@stream_socket_client('tcp://'.$host.':'.$port,$errno,$errstr,3);if(!$fp)throw new PrinterConnectionException('Drucker nicht erreichbar');
  try {$connected();stream_set_timeout($fp,3);$n=0;while($n<strlen($data)){$w=fwrite($fp,substr($data,$n));if(!$w)throw new \RuntimeException('Uebertragung unklar');$n+=$w;}}finally{fclose($fp);}
 }
 static function retryDelay(int $attempts): int
 {
     return match ($attempts) {
         1 => 10,
         2 => 30,
         3 => 60,
         4 => 120,
         default => 300,
     };
 }

 static function claimJob(int $id): ?string
 {
     $token = bin2hex(random_bytes(32));
     $now = now();

     $claimed = DB::table(self::TABLE)
         ->where('id', $id)
         ->where('state', 'pending')
         ->where(function ($query) use ($now) {
             $query->whereNull('next_attempt_at')
                 ->orWhere('next_attempt_at', '<=', $now);
         })
         ->update([
             'state' => 'claimed',
             'claim_token' => $token,
             'claimed_at' => $now,
             'attempts' => DB::raw('attempts + 1'),
             'next_attempt_at' => null,
             'updated_at' => $now,
         ]);

     return $claimed === 1 ? $token : null;
 }

 static function recoverClaims(): int
 {
     $cutoff = now()->subSeconds(120);

     DB::table(self::TABLE)
         ->where('state', 'uncertain')
         ->whereNotNull('claim_token')
         ->where('updated_at', '<=', $cutoff)
         ->update([
             'claim_token' => null,
             'claimed_at' => null,
             'next_attempt_at' => null,
             'error' => 'Interrupted transmission requires manual review',
             'updated_at' => now(),
         ]);

     DB::table(self::TABLE)
         ->where('state', 'claimed')
         ->where(function ($query) {
             $query->whereNull('claim_token')
                 ->orWhere('claim_token', '')
                 ->orWhereNull('claimed_at');
         })
         ->update([
             'state' => 'uncertain',
             'claim_token' => null,
             'claimed_at' => null,
             'next_attempt_at' => null,
             'error' => 'Incomplete claim requires manual review',
             'updated_at' => now(),
         ]);

     return DB::table(self::TABLE)
         ->where('state', 'claimed')
         ->whereNotNull('claim_token')
         ->where('claim_token', '<>', '')
         ->where('claimed_at', '<=', $cutoff)
         ->update([
             'state' => 'pending',
             'claim_token' => null,
             'claimed_at' => null,
             'next_attempt_at' => now(),
             'error' => 'Interrupted claim recovered',
             'updated_at' => now(),
         ]);
 }

 static function beginTransmission(int $id, string $token): void
 {
     $changed = DB::table(self::TABLE)
         ->where('id', $id)
         ->where('claim_token', $token)
         ->where('state', 'claimed')
         ->update([
             'state' => 'uncertain',
             'error' => 'Transmission in progress',
             'updated_at' => now(),
         ]);

     if ($changed !== 1) {
         throw new \RuntimeException('Print claim lost');
     }
 }

 static function isOrderCanceled(Order $order): bool
 {
     $status = Configuration::canceledStatus();

     return (int) $order->status_id === $status
         || $order->isCanceled();
 }

 static function assertOrderPrintable(int $orderId): void
 {
     $order = Order::find($orderId);

     if (!$order
         || !$order->isCollectionType()
         || !$order->isPaymentProcessed()
         || self::isOrderCanceled($order)) {
         throw new OrderNotPrintableException(
             'Order no longer eligible for printing'
         );
     }
 }

 static function work(): void
 {
     if (!Configuration::flag('enabled')
         || !Schema::hasTable(self::TABLE)) {
         return;
     }

     Configuration::validatePrinting();

     $statusDelay = Configuration::printingStatusDelay();

     try {
         $autoStatus = Configuration::flag('auto_status');
     } catch (\RuntimeException $e) {
         $autoStatus = false;
     }

     self::recoverClaims();

     $jobs = DB::table(self::TABLE)
         ->where('state', 'pending')
         ->where(function ($query) {
             $query->whereNull('next_attempt_at')
                 ->orWhere('next_attempt_at', '<=', now());
         })
         ->orderBy('id')
         ->limit(20)
         ->get();

     foreach ($jobs as $job) {
         $token = self::claimJob($job->id);

         if ($token === null) {
             continue;
         }

         $owned = DB::table(self::TABLE)
             ->where('id', $job->id)
             ->where('claim_token', $token);

         $started = false;

         try {
             $order = Order::find($job->order_id);

             if (!$order
                 || !$order->isCollectionType()
                 || !$order->isPaymentProcessed()
                 || self::isOrderCanceled($order)) {
                 (clone $owned)
                     ->where('state', 'claimed')
                     ->update([
                         'state' => 'skipped',
                         'claim_token' => null,
                         'claimed_at' => null,
                         'error' => null,
                         'updated_at' => now(),
                     ]);

                 continue;
             }

             self::send(
                 self::receipt($order),
                 function () use ($job, $token, &$started) {
                     self::assertOrderPrintable(
                         (int) $job->order_id
                     );

                     self::beginTransmission($job->id, $token);
                     $started = true;
                 }
             );

             $printedAt = now();
             $automatic = str_starts_with($job->dedup, 'auto-');

             (clone $owned)
                 ->where('state', 'uncertain')
                 ->update([
                     'state' => 'sent',
                     'error' => null,
                     'claim_token' => null,
                     'claimed_at' => null,
                     'printed_at' => $printedAt,
                     'status_due_at' => (
                         $automatic
                         && $autoStatus
                     ) ? $printedAt->copy()->addMinutes(
                         $statusDelay
                     ) : null,
                     'updated_at' => now(),
                 ]);

         } catch (OrderNotPrintableException $e) {
             (clone $owned)
                 ->where('state', 'claimed')
                 ->update([
                     'state' => 'skipped',
                     'claim_token' => null,
                     'claimed_at' => null,
                     'next_attempt_at' => null,
                     'error' => 'Order no longer eligible for printing',
                     'updated_at' => now(),
                 ]);

         } catch (PrinterConnectionException $e) {
             $attempts = (int) (clone $owned)->value('attempts');

             (clone $owned)
                 ->where('state', 'claimed')
                 ->update([
                     'state' => 'pending',
                     'claim_token' => null,
                     'claimed_at' => null,
                     'next_attempt_at' => now()->addSeconds(
                         self::retryDelay($attempts)
                     ),
                     'error' => 'Printer unreachable',
                     'updated_at' => now(),
                 ]);

         } catch (\Throwable $e) {
             (clone $owned)
                 ->where('state', $started ? 'uncertain' : 'claimed')
                 ->update([
                     'state' => $started ? 'uncertain' : 'failed',
                     'claim_token' => null,
                     'claimed_at' => null,
                     'error' => $started
                         ? 'Transmission uncertain'
                         : 'Print preparation failed',
                     'updated_at' => now(),
                 ]);
         }
     }
 }

 static function processStatuses(): void
 {
     if (!Configuration::flag('enabled')
         || !Schema::hasTable(self::TABLE)
         || !Configuration::flag('auto_status')) {
         return;
     }

     Configuration::validateStatuses();

     $jobs = DB::table(self::TABLE)
         ->where('state', 'sent')
         ->whereNotNull('status_due_at')
         ->whereNull('status_done_at')
         ->where('status_due_at', '<=', now())
         ->where(function ($query) {
             $query->whereNull('status_retry_at')
                 ->orWhere('status_retry_at', '<=', now());
         })
         ->orderBy('id')
         ->limit(50)
         ->get();

     foreach ($jobs as $job) {
         $attempt = null;

         try {
             DB::transaction(function () use ($job, &$attempt) {
                 $current = DB::table(self::TABLE)
                     ->where('id', $job->id)
                     ->where('state', 'sent')
                     ->whereNull('status_done_at')
                     ->where('status_due_at', '<=', now())
                     ->where(function ($query) {
                         $query->whereNull('status_retry_at')
                             ->orWhere('status_retry_at', '<=', now());
                     })
                     ->lockForUpdate()
                     ->first();

                 if (!$current) {
                     return;
                 }

                 $attempt = (int) $current->status_attempts;

                 $order = Order::query()
                     ->whereKey($current->order_id)
                     ->lockForUpdate()
                     ->first();

                 if ($order
                     && $order->isCollectionType()
                     && $order->isPaymentProcessed()
                     && !self::isOrderCanceled($order)
                     && in_array(
                         (int) $order->status_id,
                         Configuration::sourceStatuses(),
                         true
                     )) {

                     $result = $order->updateOrderStatus(
                         (int) Configuration::get('status', 3),
                         [
                             'notify' => Configuration::flag('notify_customer'),
                         ]
                     );

                     if (!$result) {
                         throw new \RuntimeException(
                             'Order status update failed'
                         );
                     }
                 }

                 DB::table(self::TABLE)
                     ->where('id', $current->id)
                     ->update([
                         'status_done_at' => now(),
                         'status_retry_at' => null,
                         'error' => null,
                         'updated_at' => now(),
                     ]);
             });

         } catch (\Throwable $e) {
             if ($attempt === null) {
                 continue;
             }

             $failures = $attempt + 1;

             DB::table(self::TABLE)
                 ->where('id', $job->id)
                 ->where('state', 'sent')
                 ->whereNull('status_done_at')
                 ->where('status_attempts', $attempt)
                 ->update([
                     'status_attempts' => $failures,
                     'status_retry_at' => now()->addSeconds(
                         self::retryDelay($failures)
                     ),
                     'error' => 'Automatic status update failed',
                     'updated_at' => now(),
                 ]);
         }
     }
 }

}
