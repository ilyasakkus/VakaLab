<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
$count=0;
function check(bool $ok,string $label): void {global $count;demand($ok,$label);echo 'PASS AI CONFIG '.(++$count).' '.$label.PHP_EOL;}
$base=require __DIR__.'/../config/example.php';
$resolve=fn(array $env)=>AiConfig::resolve($base,$env)['ai'];
$ai=$resolve([]);check($ai['provider']==='mock'&&$ai['key']==='','no credentials retains honest mock mode');
$ai=$resolve(['AI_KEY'=>'test-key','AI_MODEL'=>'configured-model']);
check($ai['provider']==='compatible'&&$ai['key']==='test-key'&&$ai['model']==='configured-model','AI_KEY enables real provider without AI_PROVIDER');
$ai=$resolve(['OPENAI_API_KEY'=>' openai-test-key ','OPENAI_MODEL'=>' chosen-model ']);
check($ai['provider']==='compatible'&&$ai['key']==='openai-test-key'&&$ai['model']==='chosen-model','OpenAI variable names and whitespace supported');
check($ai['endpoint']==='https://api.openai.com/v1/chat/completions','OpenAI endpoint is used by default');
$ai=$resolve(['AI_PROVIDER'=>'mock','OPENAI_API_KEY'=>'test-key','OPENAI_MODEL'=>'chosen-model']);
check($ai['provider']==='mock','explicit mock selection is preserved');
$ai=$resolve(['AI_PROVIDER'=>'openai','AI_KEY'=>'test-key','AI_MODEL'=>'chosen-model']);check($ai['provider']==='compatible','OpenAI provider alias accepted');
$ai=$resolve(['AI_PROVIDER'=>'openrouter','AI_KEY'=>'test-key','AI_MODEL'=>'openai/chosen-model']);check($ai['endpoint']==='https://openrouter.ai/api/v1/chat/completions'&&$ai['model']==='openai/chosen-model','OpenRouter alias keeps configured model');
$ai=$resolve(['OPENAI_BASE_URL'=>'https://proxy.example/v1/','OPENAI_API_KEY'=>'test-key','OPENAI_MODEL'=>'chosen-model']);check($ai['endpoint']==='https://proxy.example/v1/chat/completions','base URL is expanded to Chat Completions');
$ai=$resolve(['AI_KEY'=>'preferred','OPENAI_API_KEY'=>'fallback','AI_MODEL'=>'preferred-model','OPENAI_MODEL'=>'fallback-model']);check($ai['key']==='preferred'&&$ai['model']==='preferred-model','VakaLab-specific variables take precedence');
$ai=$resolve(['AI_KEY'=>'test-key']);check($ai['provider']==='compatible'&&$ai['model']==='gpt-6-luna','OpenAI uses GPT-6 Luna by default');
$configured=$base;$configured['ai']['key']='local-test-key';$configured['ai']['model']='local-model';
$local=AiConfig::resolve($configured,[]);check($local['ai']['provider']==='compatible','local config key overrides copied mock default');
$status=AiConfig::status($local);check($status['ready']&&$status['label']==='OpenAI'&&!str_contains(js($status),'local-test-key'),'browser status is useful without exposing credential');
$ai=$resolve(['AI_KEY'=>'test-key','AI_MODEL'=>'chosen-model','AI_TIMEOUT'=>'120','AI_STRUCTURED_OUTPUTS'=>'true']);check($ai['timeout']===120&&$ai['structured_outputs'],'timeout and structured-output options retained');
$db=new Db(['dsn'=>'sqlite::memory:']);Migration::run($db);Migration::run($db);
foreach(['r1','r2'] as $id)$db->insert('users',['id'=>$id,'login'=>$id,'name'=>$id,'password'=>'unused','role'=>'researcher','metadata'=>'{}','created_at'=>now()]);
$r1=['id'=>'r1','role'=>'researcher'];$r2=['id'=>'r2','role'=>'researcher'];$student=['id'=>'student','role'=>'student','owner_id'=>'r1'];
$live=AiConfig::resolve($base,['OPENAI_API_KEY'=>'test-key','AI_MODEL'=>'existing-model']);
$workspace=fn($config,$user)=>AiConfig::forWorkspace($db,$config,$user);
$initial=$workspace($live,$r1);
check($initial['ai']['model']==='gpt-6-luna'&&in_array('existing-model',$initial['ai']['choices'],true),'Luna initially selected and server model remains selectable');
$admin=new Admin(new App($db,$initial));
$admin->mutate($r1,'workspace_ai_model',['model'=>'gpt-6.2-sol','owner_id'=>'r2']);
check($workspace($live,$r1)['ai']['model']==='gpt-6.2-sol'&&$workspace($live,$student)['ai']['model']==='gpt-6.2-sol','researcher and assigned students share the saved model');
check($workspace($live,$r2)['ai']['model']==='gpt-6-luna','other workspaces keep their own settings');
$mock=$workspace(AiConfig::resolve($base,[]),$r1);
check($mock['ai']['selected_model']==='gpt-6.2-sol'&&$mock['ai']['model']==='synthetic-v1','mock requests remain identifiable when a real model is selected');
$router=$workspace(AiConfig::resolve($base,['AI_PROVIDER'=>'openrouter','AI_KEY'=>'test-key']),$r1);
check($router['ai']['model']==='openai/gpt-6-luna','OpenRouter receives its provider-prefixed model');
foreach([[$student,'gpt-6-luna'],[$r1,''],[$r1,'synthetic-v1'],[$r1,str_repeat('a',101)]] as [$actor,$model]){
    try{$admin->mutate($actor,'workspace_ai_model',['model'=>$model]);throw new RuntimeException('Unexpected model update');}
    catch(Fault $error){check(in_array($error->getCode(),[403,422],true),'invalid or unauthorized model update rejected');}
}
$proxyConfig=AiConfig::resolve($base,['AI_ENDPOINT'=>'https://proxy.example/v1/chat/completions?token=private-value','AI_MODEL'=>'custom-model','AI_KEY'=>'secret-key']);
$proxy=AiConfig::status($workspace($proxyConfig,$r1));
check($proxy['model']==='custom-model'&&!str_contains(js($proxy),'secret-key')&&!str_contains(js($proxy),'private-value'),'custom endpoint retains its model and credentials stay on server');
echo 'TOTAL AI CONFIG '.$count.' checks passed; no provider calls.'.PHP_EOL;
