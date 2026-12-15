<?php
// Compare a window of data against repeated calls to the prior adapter when supplied.
namespace SlaedMove;
if (PHP_SAPI!=='cli')exit;
$start=microtime(true);
require dirname(__DIR__,3).'/core/package.php';
require dirname(__DIR__,3).'/adapters/drupal.php';
chdir(dirname(__DIR__,2).'/runtime/jd/drupal-11.3.0');
$baseline=__NAMESPACE__.'\\drupalChunk';
if (is_file('../baseline-drupal.php')) {
    require '../baseline-drupal.php';
    $baseline=__NAMESPACE__.'\\originalDrupalBatch';
}
$loader=require 'autoload.php';
$request=\Symfony\Component\HttpFoundation\Request::create('http://127.0.0.1:18913/');
$kernel=\Drupal\Core\DrupalKernel::createFromRequest($request,$loader,'prod');
$kernel->boot();
$kernel->preHandle($request);
$sourceInfo=['home'=>'http://127.0.0.1:18913','guest'=>new \Drupal\Core\Session\AnonymousUserSession(),'folder'=>'sites/default/files','media'=>getcwd().'/sites/default/files'];
$setup=microtime(true);
$total=0;
$report=['baseline'=>$baseline];
foreach(['post'=>[0,9984,12500,34998,49992,50990,51000],'comment'=>[0,21100,99992,100000],'cat'=>[0,499],'tag'=>[0,2499],'user'=>[0,4999]] as $mode=>$positions) {
    foreach($positions as $last) {
        $times=[];
        foreach(['chunk','batch'] as $test) {
            \Drupal\Core\Database\Database::startLog('benchmark');
            $t=microtime(true);
            if ($test==='chunk') {
                [$first,$end,$next]=$baseline($mode,$last,$total);
            } else {
                [$actual,$after,$more]=drupalBatch($mode,$last,$total);
            }
            $logs=\Drupal\Core\Database\Database::getLog('benchmark');
            $times[$test]=['queries'=>count($logs),'ms'=>round((microtime(true)-$t)*1000,1)];
        }
        while ($end<$after && $next) {
            [$part,$end,$next]=$baseline($mode,$end,$total);
            $first=array_merge($first,$part);
        }
        if ($first!==$actual || $end!==$after || $more!==$next) throw new \RuntimeException("Mismatch $mode $last");
        echo "$mode $last ",count($actual)," rows $after ",round(memory_get_peak_usage(true)/1048576)," MB\n";
        $report[$mode][$last]=['rows'=>count($actual),'after'=>$after,'sha256'=>hash('sha256',serialize($actual)),'times'=>$times];
    }
}
file_put_contents('../../../reports/jd-drupal-windows.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
