<?php
namespace PrintOrders\NetworkPrinting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Igniter\Cart\Models\Order;
class Manage extends Command {
 protected $signature='printorders:manage {action} {order?}';
 protected $description='Manage PrintOrders';
 public function handle(): int {
  switch($this->argument('action')){
   case 'install': Printer::install();break;
   case 'work': Printer::work(); Printer::processStatuses();break;
   case 'test': Printer::send("PRINTORDERS\nTESTBON\nÄÖÜ äöü ß €\n",function(){});$this->info('Daten gesendet; Papier pruefen.');break;
   case 'reprint': Printer::enqueue(Order::findOrFail($this->argument('order')),true);break;
   case 'list': $this->table(['ID','Bestellung','Status','Versuche','Fehler'],DB::table(Printer::TABLE)->orderByDesc('id')->limit(30)->get(['id','order_id','state','attempts','error'])->map(fn($r)=>(array)$r)->all());break;
   default: $this->error('install | work | test | reprint ORDER_ID | list');return 1;
  }return 0;
 }
}
