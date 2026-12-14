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
    $s .= self::clean(config("printorders.restaurant_name", "RESTAURANT"))."\n";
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
  $host=config('printorders.host'); if(!filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4))throw new \RuntimeException('Drucker-IP fehlt oder ungueltig');

  $encoded = iconv('UTF-8', 'CP858//TRANSLIT', $text);

  if ($encoded === false) {
      throw new \RuntimeException('Receipt encoding failed');
  }

  $data = "\x1b@\x1bt\x13".$encoded."\n\n\n\x1dV\x00";

  $fp=@stream_socket_client('tcp://'.$host.':9100',$errno,$errstr,3);if(!$fp)throw new \RuntimeException('Drucker nicht erreichbar');
  try {$connected();stream_set_timeout($fp,3);$n=0;while($n<strlen($data)){$w=fwrite($fp,substr($data,$n));if(!$w)throw new \RuntimeException('Uebertragung unklar');$n+=$w;}}finally{fclose($fp);}
 }
 static function work(): void {
  if(!config('printorders.enabled',false)||!Schema::hasTable(self::TABLE))return;
  foreach(DB::table(self::TABLE)->where('state','pending')->where('attempts','<',10)->orderBy('id')->limit(20)->get() as $j){
   $q=DB::table(self::TABLE)->where('id',$j->id);if(!(clone $q)->where('state','pending')->update(['state'=>'claimed','attempts'=>$j->attempts+1,'updated_at'=>now()]))continue;
   $started=false;
   try {$o=Order::findOrFail($j->order_id);if(!$o->isCollectionType()||$o->isCanceled()){ $q->update(['state'=>'skipped','updated_at'=>now()]);continue; }
    self::send(self::receipt($o),function()use($q,&$started){$q->update(['state'=>'uncertain','updated_at'=>now()]);$started=true;});$printedAt = now();

    $automatic = str_starts_with($j->dedup, 'auto-');

    $q->update([
        'state' => 'sent',
        'error' => null,
        'printed_at' => $printedAt,
        'status_due_at' => (
            $automatic && config('printorders.auto_status', false)
        ) ? $printedAt->copy()->addMinutes(
            (int) config('printorders.status_delay_minutes', 5)
        ) : null,
        'updated_at' => now(),
    ]);
   }catch(\Throwable $e){$q->update(['state'=>$started?'uncertain':($j->attempts>=9?'failed':'pending'),'error'=>substr($e->getMessage(),0,500),'updated_at'=>now()]);}
  }
 }

 static function processStatuses(): void
 {
    if (!config('printorders.enabled', false)
        || !Schema::hasTable(self::TABLE)
        || !config('printorders.auto_status', false)) {
        return;
    }

    $jobs = DB::table(self::TABLE)
        ->where('state', 'sent')
        ->whereNotNull('status_due_at')
        ->whereNull('status_done_at')
        ->where('status_due_at', '<=', now())
        ->orderBy('id')
        ->limit(50)
        ->get();

    foreach ($jobs as $job) {
        try {
            DB::transaction(function () use ($job) {
                $current = DB::table(self::TABLE)
                    ->where('id', $job->id)
                    ->lockForUpdate()
                    ->first();

                if (!$current || $current->status_done_at) {
                    return;
                }

                $order = Order::query()
                    ->whereKey($job->order_id)
                    ->lockForUpdate()
                    ->first();

                if ($order
                    && $order->isCollectionType()
                    && $order->isPaymentProcessed()
                    && !$order->isCanceled()
                    && in_array(
                        (int) $order->status_id,
                        config('printorders.source_statuses', [1, 2]),
                        true
                    )) {

                    $result = $order->updateOrderStatus(
                        (int) config('printorders.status', 3),
                        [
                            'notify' => config(
                                'printorders.notify_customer',
                                true
                            ),
                        ]
                    );

                    if (!$result) {
                        throw new \RuntimeException(
                            'Statuswechsel fehlgeschlagen'
                        );
                    }
                }

                DB::table(self::TABLE)
                    ->where('id', $job->id)
                    ->update([
                        'status_done_at' => now(),
                        'error' => null,
                        'updated_at' => now(),
                    ]);
            });
        } catch (\Throwable $e) {
            report($e);

            DB::table(self::TABLE)
                ->where('id', $job->id)
                ->update([
                    'error' => 'Automatischer Statuswechsel fehlgeschlagen',
                    'updated_at' => now(),
                ]);
        }
    }
 }

}
