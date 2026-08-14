<?php
use Illuminate\Support\Facades\Artisan;
Artisan::command('gdr:info',function(){ $this->info('GDR repository root: '.config('gdr.repository_root')); });
