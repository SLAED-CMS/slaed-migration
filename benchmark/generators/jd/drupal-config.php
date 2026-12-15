<?php
if(PHP_SAPI!=='cli')exit;
chdir(dirname(__DIR__,2).'/runtime/jd/drupal-11.3.0');
$loader=require 'autoload.php';
$request=Symfony\Component\HttpFoundation\Request::create('http://127.0.0.1:18913/');
$kernel=Drupal\Core\DrupalKernel::createFromRequest($request,$loader,'prod');
$kernel->boot();
$kernel->preHandle($request);
$admin=Drupal\user\Entity\User::load(1);
$admin->setEmail('drupal-admin@example.org')->save();
if(!Drupal\taxonomy\Entity\Vocabulary::load('section')){
 Drupal\taxonomy\Entity\Vocabulary::create(['vid'=>'section','name'=>'Section'])->save();
}
$field=Drupal\field\Entity\FieldConfig::loadByName('node','article','field_tags');
$cfg=$field->getSetting('handler_settings');
$cfg['target_bundles']['section']='section';
$field->setSetting('handler_settings',$cfg)->save();
Drupal::cache('entity')->deleteAll();
