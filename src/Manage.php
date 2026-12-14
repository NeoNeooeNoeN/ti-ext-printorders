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
   case 'check':
    try {
     Configuration::flag('enabled');
     Configuration::flag('auto_status');
     Configuration::flag('notify_customer');

     Configuration::validatePrinting();
     $this->info('Printing configuration OK');

     Configuration::validateStatuses();
     $this->info('Status configuration OK');

     $this->line('Printing enabled: '.(
      Configuration::flag('enabled') ? 'yes' : 'no'
     ));

     $this->line('Automatic status enabled: '.(
      Configuration::flag('auto_status') ? 'yes' : 'no'
     ));

     return 0;
    } catch (ConfigurationException $e) {
     $this->error($e->getMessage());
     return 1;
    } catch (\Throwable $e) {
     $this->error('Configuration check failed');
     return 1;
    }

   case 'install': Printer::install();break;
   case 'work':
    $failed = false;

    try {
     Printer::work();
    } catch (ConfigurationException $e) {
     $this->error('Print processing paused: '.$e->getMessage());
     $failed = true;
    } catch (\Throwable $e) {
     $this->error('Print processing paused: configuration or runtime error');
     $failed = true;
    }

    try {
     Printer::processStatuses();
    } catch (ConfigurationException $e) {
     $this->error('Status processing paused: '.$e->getMessage());
     $failed = true;
    } catch (\Throwable $e) {
     $this->error('Status processing paused: configuration or runtime error');
     $failed = true;
    }

    return $failed ? 1 : 0;
   case 'test': Printer::send("PRINTORDERS\nTESTBON\nÄÖÜ äöü ß €\n",function(){});$this->info('Daten gesendet; Papier pruefen.');break;
   case 'reprint': Printer::enqueue(Order::findOrFail($this->argument('order')),true);break;
   case 'list': $this->table(['ID','Bestellung','Status','Versuche','Fehler'],DB::table(Printer::TABLE)->orderByDesc('id')->limit(30)->get(['id','order_id','state','attempts','error'])->map(fn($r)=>(array)$r)->all());break;
   default: $this->error('install | check | work | test | reprint ORDER_ID | list');return 1;
  }return 0;
 }
}
