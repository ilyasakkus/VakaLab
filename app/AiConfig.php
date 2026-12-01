<?php
declare(strict_types=1);

final class AiConfig {
    public const DEFAULT_MODEL='gpt-6-luna';
    public const OPENAI_ENDPOINT='https://api.openai.com/v1/chat/completions';

    private static function defaultModel(string $endpoint): string {
        return (parse_url($endpoint,PHP_URL_HOST)==='openrouter.ai'?'openai/':'').self::DEFAULT_MODEL;
    }
    /** Resolve local configuration and the common hosting/OpenAI variable names. */
    public static function resolve(array $config,?array $environment=null): array {
        $read=static function(string ...$names)use($environment): string {
            foreach($names as $name){$value=$environment!==null?($environment[$name]??''):getenv($name);if(is_string($value)&&trim($value)!=='')return trim($value);}
            return '';
        };
        $a=$config['ai']??[];
        $key=$read('AI_KEY','OPENAI_API_KEY','OPENAI_KEY');if($key==='')$key=trim((string)($a['key']??''));
        $explicit=$read('AI_PROVIDER');$provider=strtolower($explicit!==''?$explicit:(string)($a['provider']??'auto'));
        // A copied example config must not mask a supplied real key. An explicit
        // AI_PROVIDER=mock remains available for deliberate synthetic testing.
        if($provider===''||$provider==='auto'||($provider==='mock'&&$key!==''&&$explicit===''))$provider=$key!==''?'compatible':'mock';
        $endpoint=$read('AI_ENDPOINT','OPENAI_API_URL');
        if($endpoint===''){$base=$read('OPENAI_BASE_URL');if($base!==''){$base=rtrim($base,'/');$endpoint=str_ends_with($base,'/chat/completions')?$base:$base.'/chat/completions';}}
        if($endpoint==='')$endpoint=trim((string)($a['endpoint']??''));
        if($provider==='openrouter'){$provider='compatible';if($read('AI_ENDPOINT','OPENAI_API_URL','OPENAI_BASE_URL')==='')$endpoint='https://openrouter.ai/api/v1/chat/completions';}
        elseif($provider==='openai'){$provider='compatible';if($read('AI_ENDPOINT','OPENAI_API_URL','OPENAI_BASE_URL')==='')$endpoint=self::OPENAI_ENDPOINT;}
        if($endpoint==='')$endpoint=self::OPENAI_ENDPOINT;
        $model=$read('AI_MODEL','OPENAI_MODEL');if($model==='')$model=trim((string)($a['model']??''));
        if($provider!=='mock'&&($model===''||$model==='synthetic-v1'))$model=self::defaultModel($endpoint);
        $timeout=$read('AI_TIMEOUT');$structured=$read('AI_STRUCTURED_OUTPUTS');
        $config['ai']=array_replace($a,['provider'=>$provider,'key'=>$key,'model'=>$model,'endpoint'=>$endpoint,'mode'=>$a['mode']??'normal','timeout'=>$timeout!==''?max(1,(int)$timeout):(int)($a['timeout']??90),'structured_outputs'=>$structured!==''?filter_var($structured,FILTER_VALIDATE_BOOLEAN):(bool)($a['structured_outputs']??false)]);
        return $config;
    }

    public static function forWorkspace(Db $db,array $config,array $user): array {
        $owner=$user['role']==='researcher'?$user['id']:$user['owner_id'];
        $ai=&$config['ai'];$endpoint=$ai['endpoint'];$host=parse_url($endpoint,PHP_URL_HOST);
        $default=self::defaultModel($endpoint);
        $configured=$ai['model'];
        $saved=$db->one('SELECT model FROM workspace_ai_models WHERE owner_id=? AND endpoint_hash=?',[$owner,hash('sha256',$endpoint)]);
        $standard=in_array($host,['api.openai.com','openrouter.ai'],true);
        $selected=$saved['model']??($standard||$configured===''||$configured==='synthetic-v1'?$default:$configured);
        $prefix=$host==='openrouter.ai'?'openai/':'';
        $choices=[$default];
        if($standard)array_push($choices,$prefix.'gpt-6.2-sol',$prefix.'gpt-6.2-astra');
        if($configured!==''&&$configured!=='synthetic-v1')$choices[]=$configured;
        $choices[]=$selected;
        $ai['choices']=array_values(array_unique($choices));
        $ai['selected_model']=$selected;
        $ai['model']=$ai['provider']==='mock'?'synthetic-v1':$selected;
        return $config;
    }

    public static function saveModel(Db $db,array $user,array $config,mixed $model): void {
        Auth::researcher($user);
        demand(is_string($model)&&preg_match('~^[a-zA-Z0-9][a-zA-Z0-9._:/-]{0,99}$~D',$model)===1&&$model!=='synthetic-v1','Geçerli bir API model kimliği girin');
        $tail=$db->sqlite()?' ON CONFLICT(owner_id,endpoint_hash) DO UPDATE SET model=excluded.model':' ON DUPLICATE KEY UPDATE model=VALUES(model)';
        $db->q('INSERT INTO workspace_ai_models (owner_id,endpoint_hash,model) VALUES (?,?,?)'.$tail,[$user['id'],hash('sha256',$config['ai']['endpoint']),$model]);
    }

    /** Safe display information: credentials are never returned to the browser. */
    public static function status(array $config): array {
        $a=$config['ai'];$host=parse_url($a['endpoint'],PHP_URL_HOST);
        $label=$a['provider']==='mock'?'Sentetik test':($host==='api.openai.com'?'OpenAI':($host==='openrouter.ai'?'OpenRouter':'AI sağlayıcısı'));
        $url=parse_url($a['endpoint'])?:[];
        $displayEndpoint=isset($url['scheme'],$url['host'])?$url['scheme'].'://'.$url['host'].(isset($url['port'])?':'.$url['port']:'').($url['path']??''):'';
        return ['label'=>$label,'model'=>$a['model'],'selected_model'=>$a['selected_model']??$a['model'],'choices'=>$a['choices']??[],
            'endpoint'=>$displayEndpoint,'ready'=>$a['provider']==='compatible'&&$a['key']!==''&&$a['model']!==''&&str_starts_with($a['endpoint'],'https://')];
    }
}
