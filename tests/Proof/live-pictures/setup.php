<?php
require __DIR__.'/../../../vendor/autoload.php';
$app=require __DIR__.'/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(config('database.default')!=='sqlite' || !str_starts_with(config('database.connections.sqlite.database'),sys_get_temp_dir().'/cuepath-audio-integration-')) throw new RuntimeException('Isolated temporary proof database required.');
if (($argv[1] ?? '') === 'cleanup') { foreach (App\Models\StudioAudioSession::all() as $session) app(App\StudioAudioTransport::class)->revoke($session); foreach(App\Models\StudioInputSession::all() as $session) foreach($session->prepared_inputs ?? [] as $id) app(App\StudioPictureTransport::class)->revoke($session,$id); exit; }
Illuminate\Support\Facades\Artisan::call('migrate',['--force'=>true]);
$user=App\Models\User::factory()->create(['studio_live_until'=>now()->addMonth(),'paid_until'=>now()->addMonth(),'name'=>'Audio proof','email'=>'audio-proof@example.test','password'=>getenv('AUDIO_PROOF_PASSWORD')]);
$state=App\Models\StudioState::forUser($user);
file_put_contents(getenv('AUDIO_PROOF_TOKEN_FILE'),$state->output_token);
echo "Isolated proof database ready\n";
