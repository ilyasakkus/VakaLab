<?php
declare(strict_types=1);

final class Forum {
    public const QUESTIONS=['before'=>['Bu vakadaki temel problemi nasıl değerlendiriyorsunuz?','Kararınız nedir?','Bu kararı neden veriyorsunuz?'],'after'=>['Nihai kararınız nedir?']];
    public function __construct(private App $app) {}

    public static function contributions(Db $db,string $appId,string $phase): array {
        return $db->all('SELECT p.id,p.parent_id,p.body,p.rich_text,p.created_at FROM forum_posts p JOIN case_forums f ON f.id=p.forum_id WHERE p.app_id=? AND f.phase=? ORDER BY p.created_at,p.id',[$appId,$phase]);
    }

    public static function answer(Db $db,array $a,string $phase): string {
        $snapshot=$db->one('SELECT body FROM snapshots WHERE app_id=? AND kind=?',[$a['id'],$phase==='before'?'initial':'submit']);$body=$snapshot?obj($snapshot['body']):[];
        if(array_key_exists('forum_posts',$body))return implode("\n\n",array_column($body['forum_posts'],'body'));
        $posts=self::contributions($db,$a['id'],$phase);if($posts)return implode("\n\n",array_column($posts,'body'));
        // A student who already finished the old initial form retains that original evidence.
        if($phase==='before'&&$snapshot){$lines=[];foreach(['problem'=>'Temel problem','decision'=>'Karar','reason'=>'Gerekçe'] as $key=>$title)if(trim($body[$key]??'')!=='')$lines[]=$title.': '.$body[$key];return implode("\n",$lines);}
        return '';
    }

    public static function reviewQuestions(Db $db,array $a): array {
        $draft=obj($a['draft']);$out=[];
        if(($draft['response_mode']??'')==='forum'){
            foreach(['before','after'] as $phase)$out[]=['source_id'=>'forum_'.$phase,'section'=>'Genel Tartışma Forumu ('.($phase==='before'?'Önce':'Sonra').')','question'=>implode(' ',self::QUESTIONS[$phase]),'answer'=>self::answer($db,$a,$phase)];
            $out[]=['source_id'=>'reflection','section'=>'Yansıtma','question'=>Review::QUESTIONS[6]['reflection'],'answer'=>$draft['reflection']??''];return $out;
        }
        foreach(Review::QUESTIONS as $step=>$questions)foreach($questions as $key=>$question)$out[]=['source_id'=>$key,'section'=>[3=>'Başlangıç değerlendirmesi',4=>'Nihai değerlendirme',6=>'Yansıtma'][$step],'question'=>$question,'answer'=>$draft[$key]??''];return $out;
    }

    public function research(array $u,string $appId): array {
        Auth::researcher($u);$a=$this->app->access($u,$appId);$db=$this->app->db;$stages=[];
        foreach(['before'=>'initial','after'=>'submit'] as $phase=>$kind){
            $snapshot=$db->one('SELECT body,created_at FROM snapshots WHERE app_id=? AND kind=?',[$appId,$kind]);$body=$snapshot?obj($snapshot['body']):[];
            $stages[$phase]=['phase'=>$phase,'title'=>'Genel Tartışma Forumu ('.($phase==='before'?'Önce':'Sonra').')','questions'=>self::QUESTIONS[$phase],'own_posts'=>[],'received_replies'=>[],'reaction_events'=>[],'snapshot_at'=>$snapshot['created_at']??null,'snapshot_post_ids'=>array_column($body['forum_posts']??[],'id'),'snapshot_source'=>array_key_exists('forum_posts',$body)?'forum':($snapshot?'individual':'none')];
        }
        $rows=$db->all('SELECT p.*,f.phase,a.attempt_no,u.name author,u.login author_login,parent.app_id parent_app_id,parent.user_id parent_user_id,parent.body parent_body,recipient.name parent_author FROM forum_posts p JOIN case_forums f ON f.id=p.forum_id JOIN applications a ON a.id=p.app_id JOIN users u ON u.id=p.user_id LEFT JOIN forum_posts parent ON parent.id=p.parent_id AND parent.forum_id=p.forum_id LEFT JOIN users recipient ON recipient.id=parent.user_id WHERE f.case_id=? AND (p.app_id=? OR parent.app_id=?) ORDER BY p.created_at,p.id',[$a['case_id'],$appId,$appId]);
        foreach($rows as $row){
            unset($row['client_key']);$row['rich_text']=obj($row['rich_text'])?:null;$phase=$row['phase'];$row['captured']=in_array($row['id'],$stages[$phase]['snapshot_post_ids'],true);
            if($row['app_id']===$appId&&$row['user_id']===$a['user_id'])$stages[$phase]['own_posts'][]=$row;
            if($row['parent_app_id']===$appId&&$row['parent_user_id']===$a['user_id']&&$row['user_id']!==$a['user_id'])$stages[$phase]['received_replies'][]=$row;
        }
        $history=$db->all('SELECT e.id,e.app_id,e.post_id,e.post_sequence,e.user_id,e.reaction,e.previous_value,e.new_value,e.created_at,
                actor.name actor_name,p.user_id author_id,author.name author_name,SUBSTR(p.body,1,180) excerpt,f.phase
            FROM forum_reaction_events e JOIN forum_posts p ON p.id=e.post_id JOIN case_forums f ON f.id=p.forum_id
            JOIN users actor ON actor.id=e.user_id JOIN users author ON author.id=p.user_id
            WHERE f.case_id=? AND (e.app_id=? OR p.app_id=?) AND e.previous_value<>e.new_value ORDER BY e.created_at,e.post_id,e.post_sequence',
            [$a['case_id'],$appId,$appId]);
        foreach($history as $event)$stages[$event['phase']]['reaction_events'][]=$event;
        foreach($stages as &$stage){
            $posts=$stage['own_posts'];$replies=array_values(array_filter($posts,fn($p)=>$p['parent_id']!==null));$sent=array_filter($replies,fn($p)=>$p['parent_user_id']!==$a['user_id']);
            $peers=array_unique(array_merge(array_column($sent,'parent_user_id'),array_column($stage['received_replies'],'user_id')));
            $stage['statistics']=['posts'=>count($posts),'root_posts'=>count($posts)-count($replies),'replies'=>count($replies),'peer_replies_sent'=>count($sent),'peer_replies_received'=>count($stage['received_replies']),'peers'=>count($peers)];
        }unset($stage);return $stages;
    }

    public static function ensure(Db $db,string $caseId): void {
        $tail=$db->sqlite()?' ON CONFLICT(case_id,phase) DO NOTHING':' ON DUPLICATE KEY UPDATE id=id';
        foreach(['before','after'] as $phase)$db->q('INSERT INTO case_forums (id,case_id,phase,created_at) VALUES (?,?,?,?)'.$tail,[uid(),$caseId,$phase,now()]);
    }

    private function board(array $a,string $phase): array {
        demand(in_array($phase,['before','after'],true),'Tartışma aşaması geçersiz');
        $board=$this->app->db->one('SELECT * FROM case_forums WHERE case_id=? AND phase=?',[$a['case_id'],$phase]);
        demand((bool)$board,'Vaka forumları hazırlanamadı. Sayfayı yenileyin.',503);return $board;
    }

    private function exposure(string $appId): ?array {
        return $this->app->db->one("SELECT id,created_at FROM messages WHERE app_id=? AND role='assistant' AND status IN ('completed','partial') ORDER BY seq LIMIT 1",[$appId]);
    }

    private function permission(array $u,array $a,array $board): array {
        $own=(int)$this->app->db->one('SELECT COUNT(*) n FROM forum_posts WHERE forum_id=? AND app_id=?',[$board['id'],$a['id']])['n'];
        $result=['own_post_count'=>$own,'first_post_required'=>false,'can_read'=>false,'can_post'=>false,'reason'=>''];
        if($u['role']==='researcher')return array_replace($result,['can_read'=>true,'reason'=>'Araştırmacı görünümü · Salt okunur.']);
        if($board['phase']==='after'&&!$this->exposure($a['id'])){
            $result['reason']='Tartışma Forumu (Sonra), bireysel AI sohbetinde bir yanıt aldıktan sonra açılır.';
            return $result;
        }
        $closed=$a['state']==='submitted'?'Çalışmanız teslim edildi.':(Scope::collectionClosed($a)?'Bu vakada veri toplama kapalı.':($board['phase']==='before'&&$a['initial_at']?'AI öncesi tartışmayı tamamladınız.':''));
        $result['can_post']=$closed==='';
        $result['can_read']=$own>0;
        $result['first_post_required']=$own===0;
        $result['reason']=$closed;
        if(!$own)$result['reason']=$closed===''?'Diğer öğrencilerin mesajlarını görmek için önce kendi görüşünüzü paylaşın.':$closed.' Bu forumda paylaşılmış bir mesajınız olmadığı için tartışma kapalı.';
        return $result;
    }

    private function lockedBoard(array $u,string $appId,string $phase): array {
        $db=$this->app->db;
        $a=$db->lock($appId);
        demand($a['user_id']===$u['id'],'Bu çalışmaya erişemezsiniz',403);
        $lock=$db->sqlite()?'':' FOR UPDATE';
        $case=$db->one('SELECT * FROM cases WHERE id=?'.$lock,[$a['case_id']]);
        $assignment=$db->one('SELECT * FROM assignments WHERE case_id=? AND user_id=?'.$lock,[$a['case_id'],$u['id']]);
        demand($assignment&&(bool)$assignment['active']&&!(bool)$case['stop_access']&&in_array($case['status'],['active','closed'],true),'Vaka erişime kapalı',403);
        $a['collection_closed_at']=$case['collection_closed_at'];
        $a['allow_late']=$assignment['allow_late'];
        return [$a,$this->board($a,$phase)];
    }

    public function react(array $u,string $appId,array $p): array {
        demand($u['role']==='student','Tepki vermek için öğrenci hesabı gerekli.',403);
        $phase=$p['phase']??'';$post=$p['post_id']??'';$key=$p['key']??'';$kind=$p['reaction']??'';$active=$p['active']??null;
        demand(is_string($phase) && is_string($post) && $post!=='' && strlen($post)<=64,'Forum veya mesaj geçersiz.');
        demand(in_array($kind,['favorite','like','dislike'],true) && is_bool($active),'Tepki geçersiz.');
        demand(is_string($key) && preg_match('/^[A-Za-z0-9_-]{16,100}$/D',$key)===1,'İşlem kimliği geçersiz.');
        $this->app->access($u,$appId);
        $db=$this->app->db;
        return $db->tx(function()use($u,$appId,$phase,$post,$kind,$active,$key,$db){
            [$a,$board]=$this->lockedBoard($u,$appId,$phase);
            $permission=$this->permission($u,$a,$board);
            demand($permission['can_post'] && $permission['can_read'],$permission['reason'],409);
            demand((bool)$db->one('SELECT id FROM forum_posts WHERE id=? AND forum_id=?',[$post,$board['id']]),'Mesaj bu forumda bulunamadı.',404);
            return ['reactions'=>ForumReactions::change($db,$u['id'],$appId,$post,$kind,$active,$key)];
        });
    }

    private function project(array $row,array $u): array {
        $rich=obj($row['rich_text']);
        return ['id'=>$row['id'],'parent_id'=>$row['parent_id'],'author_id'=>$row['user_id'],'author'=>$row['author'],'body'=>$row['body'],'rich_text'=>$rich?:null,'created_at'=>$row['created_at'],'is_own'=>$row['user_id']===$u['id']];
    }

    public function listing(array $u,string $appId,string $phase,string $after='',bool $latest=false,string $before=''): array {
        $a=$this->app->access($u,$appId);$board=$this->board($a,$phase);$permission=$this->permission($u,$a,$board);
        $out=['id'=>$board['id'],'phase'=>$phase,'title'=>'Genel Tartışma Forumu ('.($phase==='before'?'Önce':'Sonra').')','questions'=>self::QUESTIONS[$phase],'posts'=>[],'has_more'=>false,'next_after'=>'']+$permission;
        if(!$permission['can_read'])return $out;
        $backward=$latest||$before!=='';
        demand(!($backward&&$after!=='')&&!($latest&&$before!==''),'Forum sayfalama yönü geçersiz');
        $where='p.forum_id=?';$params=[$board['id']];
        $cursorId=$before!==''?$before:$after;
        if($cursorId!==''){
            $cursor=$this->app->db->one('SELECT id,created_at FROM forum_posts WHERE id=? AND forum_id=?',[$cursorId,$board['id']]);
            demand((bool)$cursor,'Forum sayfa işareti geçersiz');
            $op=$backward?'<':'>';
            $where.=" AND (p.created_at $op ? OR (p.created_at=? AND p.id $op ?))";
            array_push($params,$cursor['created_at'],$cursor['created_at'],$cursor['id']);
        }
        $order=$backward?'p.created_at DESC,p.id DESC':'p.created_at,p.id';
        $rows=$this->app->db->all('SELECT p.*,u.name author FROM forum_posts p JOIN users u ON u.id=p.user_id WHERE '.$where.' ORDER BY '.$order.' LIMIT 101',$params);
        $out['has_more']=count($rows)>100;
        $extra=$out['has_more']?array_pop($rows):null;
        if($backward){
            $rows=array_reverse($rows);
            $out['previous_after']=$extra['id']??'';
        }
        $states=ForumReactions::summaries($this->app->db,array_column($rows,'id'),$u['id']);
        $out['posts']=array_map(fn($row)=>$this->project($row,$u)+['reactions'=>$states[$row['id']]??ForumReactions::EMPTY_STATE],$rows);
        if($rows)$out['next_after']=$rows[count($rows)-1]['id'];return $out;
    }

    public function post(array $u,string $appId,array $p): array {
        demand($u['role']==='student','Yalnız öğrenciler forum mesajı yazabilir',403);
        $this->app->access($u,$appId);$phase=$p['phase']??'';demand(is_string($phase),'Tartışma aşaması gerekli');
        $body=$p['body']??null;$key=$p['key']??null;$parent=$p['parent_id']??null;
        demand(is_string($body)&&strlen($body)<=32000&&mb_strlen($body)<=8000&&preg_match('/[^\p{Z}\p{C}\s]/u',$body)===1,'Mesaj boş olamaz ve en fazla 8.000 karakter olabilir');
        demand(is_string($key)&&preg_match('/^[A-Za-z0-9_-]{16,100}$/D',$key)===1,'Mesaj kimliği geçersiz');
        demand($parent===null||(is_string($parent)&&strlen($parent)>0&&strlen($parent)<=64),'Yanıt verilen mesaj geçersiz');
        $rich=$p['rich_text']??null;
        if($rich!==null){demand(is_array($rich),'Biçimlendirme geçersiz');$rich=RichText::normalize(['reflection'=>$rich],['reflection'=>$body])['reflection'];}
        $richJson=$rich===null?'{}':js($rich);$db=$this->app->db;
        return $db->tx(function()use($db,$u,$appId,$phase,$body,$key,$parent,$richJson){
            [$a,$board]=$this->lockedBoard($u,$appId,$phase);
            $old=$db->one('SELECT p.*,u.name author FROM forum_posts p JOIN users u ON u.id=p.user_id WHERE p.app_id=? AND p.forum_id=? AND p.client_key=?',[$appId,$board['id'],$key]);
            if($old){demand($old['body']===$body&&$old['parent_id']===$parent&&$old['rich_text']===$richJson,'Bu mesaj kimliği başka bir mesaja ait',409);return ['post'=>$this->project($old,$u),'duplicate'=>true];}
            $permission=$this->permission($u,$a,$board);demand($permission['can_post'],$permission['reason'],409);
            if($parent!==null){
                demand($permission['can_read'],'İlk mesajınızı bağımsız bir görüş olarak paylaşın.',409);
                demand((bool)$db->one('SELECT id FROM forum_posts WHERE id=? AND forum_id=?',[$parent,$board['id']]),'Yalnız aynı forumdaki bir mesaja yanıt verebilirsiniz',422);
            }
            $count=(int)$db->one('SELECT COUNT(*) n FROM forum_posts WHERE app_id=? AND created_at>?',[$appId,gmdate('Y-m-d\TH:i:s\Z',time()-60)])['n'];demand($count<20,'Çok hızlı mesaj gönderiyorsunuz. Biraz bekleyin.',429);
            $post=['id'=>uid(),'forum_id'=>$board['id'],'app_id'=>$appId,'user_id'=>$u['id'],'version_id'=>$a['version_id'],'parent_id'=>$parent,'client_key'=>$key,'body'=>$body,'rich_text'=>$richJson,'created_at'=>now()];$db->insert('forum_posts',$post);Research::capture($db,$post);
            $exposure=$phase==='after'?$this->exposure($appId):null;
            $db->audit($u['id'],'forum_post',$appId,'',['post_id'=>$post['id'],'case_id'=>$a['case_id'],'phase'=>$phase,'parent_id'=>$parent,'first_ai_message_id'=>$exposure['id']??null,'first_ai_at'=>$exposure['created_at']??null]);
            $post['author']=$u['name'];return ['post'=>$this->project($post,$u),'duplicate'=>false];
        });
    }
}
