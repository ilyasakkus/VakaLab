<?php
declare(strict_types=1);
final class Admin {
    public function __construct(private App $app) {}

    private static function caseFormatting(array $content,array $fields): array {
        $rich=$content['rich_text']??[];
        demand(is_array($rich),'Editör verisi geçersiz');
        return RichText::normalize($rich,$content,$fields);
    }

    private static function caseContent(array $p): array {
        $materials=$p['materials']??[];
        $materialData=is_string($materials)?obj($materials):$materials;
        if(isset($materialData['rich_text']))self::caseFormatting($materialData,['video_desc']);
        $quiz=$p['quiz']??[];
        $quizData=is_string($quiz)?obj($quiz):$quiz;
        $questions=$quizData['questions']??$quizData;
        demand(is_array($questions),'Quiz soruları geçersiz');
        foreach($questions as $question)
            if(isset($question['rich_text']))self::caseFormatting($question,['question','explanation']);
        return [
            'body'=>$p['body'],'instructions'=>$p['instructions']??'','notes'=>$p['notes']??'',
            'rich_text'=>js(self::caseFormatting($p,['body','instructions','notes'])),
            'materials'=>is_string($materials)?$materials:js($materials),
            'quiz'=>is_string($quiz)?$quiz:js($quiz)
        ];
    }

    public function dashboard(array $u): array {
        Auth::researcher($u);$db=$this->app->db;
        $cases=$db->all('SELECT c.*,v.body,v.instructions,v.notes,v.version,v.materials,v.quiz,v.rich_text FROM cases c JOIN case_versions v ON v.id=c.current_version WHERE c.owner_id=? ORDER BY position',[$u['id']]);
        $cids=array_column($cases,'id');$inCase=fn($row)=>in_array($row['case_id'],$cids,true);
        $assignments=array_values(array_filter($db->all('SELECT * FROM assignments'),$inCase));
        $apps=array_values(array_filter($db->all('SELECT id,user_id,case_id,version_id,attempt_no,state,initial_at,submitted_at,last_section,last_activity,active_request,excluded,draft FROM applications ORDER BY attempt_no DESC'),$inCase));
        $forumCounts=[];foreach($db->all('SELECT p.app_id,f.phase,COUNT(*) n FROM forum_posts p JOIN case_forums f ON f.id=p.forum_id JOIN cases c ON c.id=f.case_id WHERE c.owner_id=? GROUP BY p.app_id,f.phase',[$u['id']]) as $row)$forumCounts[$row['app_id']][$row['phase']]=(int)$row['n'];
        foreach($apps as &$application){$application['response_mode']=(obj($application['draft'])['response_mode']??'')==='forum'?'forum':'individual';unset($application['draft']);$application['forum_participation']=array_replace(['before'=>0,'after'=>0],$forumCounts[$application['id']]??[]);}unset($application);
        $aids=array_column($apps,'id');$inApp=fn($row)=>in_array($row['app_id'],$aids,true);
        $users=$db->all('SELECT id,login,name,role,status,metadata,test,owner_id FROM users ORDER BY login');
        $users=array_values(array_filter($users,fn($row)=>$row['owner_id']===$u['id']||$row['id']===$u['id']));
        foreach($users as &$row)if($row['owner_id']!==$u['id'])$row['metadata']='{}';unset($row);
        $defids=array_column($cases,'rubric_id');
        foreach($db->all('SELECT ml.definition_id,a.case_id FROM message_labels ml JOIN messages m ON m.id=ml.message_id JOIN applications a ON a.id=m.app_id') as $row)if($inCase($row))$defids[]=$row['definition_id'];
        foreach($db->all('SELECT r.rubric_id,a.case_id FROM analysis_runs r JOIN applications a ON a.id=r.app_id') as $row)if($inCase($row))$defids[]=$row['rubric_id'];
        $defs=array_values(array_filter($db->all('SELECT * FROM definitions ORDER BY created_at,version'),fn($row)=>$row['owner_id']===$u['id']||in_array($row['id'],$defids,true)));
        $targets=array_merge($cids,$aids,array_column($assignments,'id'),array_column($defs,'id'));
        return ['ai_settings'=>AiConfig::status($this->app->config),'users'=>$users,'cases'=>$cases,'versions'=>array_values(array_filter($db->all('SELECT id,case_id,version FROM case_versions ORDER BY case_id,version'),$inCase)),
            'assignments'=>$assignments,'applications'=>$apps,
            'analysis_status'=>array_values(array_filter($db->all("SELECT r.app_id,MAX(CASE WHEN s.status='completed' THEN s.step ELSE 0 END) completed_step,MAX(CASE WHEN s.directive IN ('holistic-v1','holistic-v2') THEN 3 ELSE 1 END) review_version FROM analysis_runs r LEFT JOIN analysis_steps s ON s.run_id=r.id GROUP BY r.app_id"),$inApp)),
            'report_status'=>array_values(array_filter($db->all('SELECT app_id,MAX(approved_at) approved_at,MAX(published_at) published_at FROM reports GROUP BY app_id'),$inApp)),
            'technical'=>array_values(array_filter($db->all("SELECT DISTINCT app_id FROM ai_requests WHERE status IN ('failed','partial')"),$inApp)),
            'definitions'=>$defs,'audit'=>array_slice(array_values(array_filter($db->all('SELECT * FROM audit ORDER BY created_at DESC'),fn($row)=>$row['actor']===$u['id']||in_array($row['target'],$targets,true))),0,100)];
    }
    private function deleteParticipant(array $u,string $id,array $p): array {
        $db=$this->app->db;
        $user=Scope::owned($db,$u,'users',$id,true);
        demand($id!==$u['id'],'Kendi hesabınızı silemezsiniz',403);
        if($user['status']==='deleted')return ['deleted'=>true];

        $cases=$db->all('SELECT c.id,c.title FROM cases c WHERE c.owner_id=? AND EXISTS
            (SELECT 1 FROM applications a WHERE a.case_id=c.id AND a.user_id=?) ORDER BY c.title,c.id',[$u['id'],$id]);
        $summary=['id'=>$id,'name'=>$user['name'],'login'=>$user['login'],'role'=>$user['role'],'cases'=>$cases];
        $confirmation=hash('sha256',js($summary));
        if(($p['confirmation']??null)!==$confirmation)return $summary+['confirmation'=>$confirmation];

        $db->q('UPDATE assignments SET active=0,allow_late=0 WHERE user_id=?',[$id]);
        // Historical reports and forum reply chains still refer to this participant ID.
        $db->q("UPDATE users SET status='deleted',login=?,name=?,password=?,metadata='{}' WHERE id=?",
            ['silinmis-'.uid(),'Silinmiş kullanıcı','',$id]);
        $db->audit($u['id'],'delete_participant',$id,'',['case_ids'=>array_column($cases,'id')]);
        return ['deleted'=>true];
    }

    public function mutate(array $u,string $op,array $p,array $uploads=[]): array {
        Auth::researcher($u);$db=$this->app->db;$reason=trim($p['reason']??'');if(in_array($op,['new_attempt','labels','note','exclude','resolve_request','resolve_analysis'],true))demand($reason!=='','İşlem gerekçesi gerekli');
        return $db->tx(function()use($db,$u,$op,$p,$reason,$uploads){$id=$p['id']??uid();
            switch($op){
            case 'workspace_ai_model':
                AiConfig::saveModel($db,$u,$this->app->config,$p['model']??null);
                $db->audit($u['id'],$op,$u['id'],'',['model'=>$p['model']]);
                return ['model'=>$p['model']];
            case 'delete_participant':
                return $this->deleteParticipant($u,$id,$p);
            case 'reset_password':
                $student=Scope::owned($db,$u,'users',$id,true);demand($student['role']==='student','Yalnız öğrenci şifresi sıfırlanabilir',403);
                demand($student['status']!=='deleted','Bu hesap silinmiş',409);
                demand(is_string($p['password']??null),'Yeni şifre gerekli');Auth::validatePassword($p['password']);
                $db->q('UPDATE users SET password=? WHERE id=?',[password_hash($p['password'],PASSWORD_DEFAULT),$id]);break;
            case 'new_attempt':
                $previous=Scope::application($db,$u,$p['app_id']);
                $student=Scope::owned($db,$u,'users',$previous['user_id'],true);
                demand($student['status']!=='deleted','Bu hesap silinmiş',409);
                $assignment=$db->one('SELECT * FROM assignments WHERE user_id=? AND case_id=?'.($db->sqlite()?'':' FOR UPDATE'),[$previous['user_id'],$previous['case_id']]);
                demand($assignment&&(bool)$assignment['active'],'Önce öğrencinin vaka atamasını etkinleştirin',409);
                $case=Scope::owned($db,$u,'cases',$previous['case_id']);
                demand(in_array($case['status'],['active','closed'],true)&&!$case['stop_access'],'Vaka erişime kapalı',409);
                $latest=$db->one('SELECT * FROM applications WHERE user_id=? AND case_id=? ORDER BY attempt_no DESC LIMIT 1',[$previous['user_id'],$previous['case_id']]);
                // Retrying the same operation returns the already-created successor.
                if($latest['id']!==$previous['id'])return ['id'=>$latest['id'],'attempt_no'=>(int)$latest['attempt_no']];
                demand($previous['state']==='submitted'&&(bool)$previous['submitted_at']&&!$previous['active_request'],'Yalnız teslim edilmiş çalışma için yeni deneme açılabilir',409);
                $id=uid();$number=(int)$previous['attempt_no']+1;
                $db->insert('applications',['id'=>$id,'user_id'=>$previous['user_id'],'case_id'=>$previous['case_id'],'version_id'=>$previous['version_id'],'attempt_no'=>$number,'state'=>'initial','revision'=>0,'draft'=>js(Rules::draft([])),'created_at'=>now()]);
                if($case['collection_closed_at'])$db->q('UPDATE assignments SET allow_late=1 WHERE id=?',[$assignment['id']]);
                $db->audit($u['id'],$op,$id,$reason,['app_id'=>$id,'previous_app_id'=>$previous['id'],'case_id'=>$previous['case_id'],'user_id'=>$previous['user_id'],'attempt_no'=>$number,'late_access'=>(bool)$case['collection_closed_at']]);
                return ['id'=>$id,'attempt_no'=>$number];
            case 'participant':
                $old=$db->one('SELECT * FROM users WHERE id=?'.($db->sqlite()?'':' FOR UPDATE'),[$id]);if($old)Scope::owned($db,$u,'users',$id);
                demand(($old['status']??null)!=='deleted','Bu hesap silinmiş',409);
                $role=$old['role']??($p['role']??'student');demand(in_array($role,['student','researcher'],true),'Hesap türü geçersiz');
                $login=trim($p['login']??'');demand($login!==''&&strlen($login)<=100,'Öğrenci numarası gerekli');$status=$p['status']??'active';demand(in_array($status,['active','frozen','archived'],true),'Hesap durumu geçersiz');
                $meta=array_replace($old?obj($old['metadata']):[],$p['metadata']??[]);demand(is_array($meta),'Profil bilgisi geçersiz');$pass=$p['password']??'';if(!$old||$pass!=='')Auth::validatePassword($pass);
                $hash=$pass!==''?password_hash($pass,PASSWORD_DEFAULT):$old['password'];
                if($old)$db->q('UPDATE users SET login=?,name=?,password=?,status=?,metadata=? WHERE id=?',[$login,$p['name']??'',$hash,$status,js($meta),$id]);
                else $db->insert('users',['id'=>$id,'login'=>$login,'name'=>$p['name']??'','password'=>$hash,'role'=>$role,'owner_id'=>$u['id'],'status'=>$status,'metadata'=>js($meta),'test'=>$this->app->config['env']==='test'?1:0,'created_at'=>now()]);break;
            case 'case':
                $old=$db->one('SELECT * FROM cases WHERE id=?'.($db->sqlite()?'':' FOR UPDATE'),[$id]);if($old)Scope::owned($db,$u,'cases',$id);$status=$p['status']??'draft';demand(in_array($status,['draft','active','closed','archived'],true),'Vaka durumu geçersiz');demand(trim($p['title']??'')!==''&&trim($p['body']??'')!=='','Başlık ve metin gerekli');
                $rubric=($p['rubric_id']??'')?:null;if($rubric){Scope::owned($db,$u,'definitions',$rubric);demand((bool)$db->one("SELECT id FROM definitions WHERE id=? AND family='rubric' AND archived=0 AND deleted_at IS NULL",[$rubric]),'Rubrik yok');}
                if(!$old)$db->insert('cases',['owner_id'=>$u['id'],'id'=>$id,'title'=>$p['title'],'position'=>(int)($p['position']??1),'status'=>$status,'practice'=>!empty($p['practice'])?1:0,'test'=>$this->app->config['env']==='test'?1:0,'stop_access'=>!empty($p['stop_access'])?1:0,'rubric_id'=>$rubric]);
                else $db->q('UPDATE cases SET title=?,position=?,status=?,practice=?,stop_access=?,rubric_id=? WHERE id=?',[$p['title'],(int)($p['position']??1),$status,!empty($p['practice'])?1:0,!empty($p['stop_access'])?1:0,$rubric,$id]);
                $v=(int)($db->one('SELECT MAX(version) n FROM case_versions WHERE case_id=?',[$id])['n']??0)+1;$vid=uid();
                if($old && !array_key_exists('quiz',$p)){
                    $previous=$db->one('SELECT quiz FROM case_versions WHERE id=?',[$old['current_version']]);
                    $p['quiz']=$previous['quiz']??[];
                }
                $materials=$p['materials']??[];
                if(is_string($materials))$materials=obj($materials);
                demand(is_array($materials),'Kaynak listesi geçersiz.');
                if(isset($materials['items']) || $uploads)$p['materials']=CaseResources::prepare($db,$id,$materials,$uploads);
                $db->insert('case_versions',['id'=>$vid,'case_id'=>$id,'version'=>$v,'created_at'=>now()]+self::caseContent($p));
                $db->q('UPDATE cases SET current_version=? WHERE id=?',[$vid,$id]);Forum::ensure($db,$id);break;
            case 'assign':case 'assign_bulk':case 'late_access':
                $case=Scope::owned($db,$u,'cases',$p['case_id']);
                if($op==='late_access'&&!empty($p['open']))demand((bool)$case['collection_closed_at'],'Ek süre için önce bu vakada veri toplamayı kapatın');
                $ids=$op==='assign'?[$p['user_id']]:($p['user_ids']??[]);demand(is_array($ids)&&count($ids)>0&&count($ids)<=1000,'En az bir öğrenci seçin');
                foreach(array_unique($ids) as $sid){
                    $student=Scope::owned($db,$u,'users',$sid,true);demand($student['role']==='student'&&$student['status']!=='deleted','Öğrenci yok');
                    $old=$db->one('SELECT * FROM assignments WHERE user_id=? AND case_id=?',[$sid,$p['case_id']]);
                    if($op==='late_access'){
                        demand($old&&(bool)$old['active'],'Önce vakaya atayın');$id=$old['id'];
                        $db->q('UPDATE assignments SET allow_late=? WHERE id=?',[(int)(bool)($p['open']??false),$id]);
                    }else{
                        if($old){$id=$old['id'];$db->q('UPDATE assignments SET active=?,allow_late=0 WHERE id=?',[(int)(bool)$p['active'],$id]);}
                        else{$id=uid();$db->insert('assignments',['id'=>$id,'user_id'=>$sid,'case_id'=>$p['case_id'],'active'=>(int)(bool)$p['active']]);}
                    }
                    $db->audit($u['id'],$op,$id,$reason,['case_id'=>$p['case_id'],'user_id'=>$sid,'active'=>$p['active']??null,'open'=>$p['open']??null]);
                }return ['id'=>$id,'count'=>count(array_unique($ids))];
            case 'collection':
                Scope::owned($db,$u,'cases',$p['case_id']);$id=$p['case_id'];
                $db->q('UPDATE cases SET collection_closed_at=? WHERE id=?',[!empty($p['closed'])?now():null,$id]);
                $db->q('UPDATE assignments SET allow_late=0 WHERE case_id=?',[$id]);break;
            case 'delete_definition':
                $d=Scope::owned($db,$u,'definitions',$id);demand($d['owner_id']===$u['id'],'Tanımı yalnız sahibi silebilir',403);
                // Remove the whole version chain from new choices, preserving all historical references.
                $root=$d;while($root['parent_id'])$root=$db->one('SELECT * FROM definitions WHERE id=?',[$root['parent_id']]);
                $queue=[$root['id']];while($queue){$did=array_shift($queue);foreach($db->all('SELECT id FROM definitions WHERE parent_id=?',[$did]) as $child)$queue[]=$child['id'];$db->q('UPDATE definitions SET deleted_at=?,archived=1 WHERE id=?',[now(),$did]);}break;
            case 'definition':
                $family=$p['family']??'';demand(in_array($family,['rubric','label'],true),'Tanım tipi geçersiz');$body=$p['body']??[];if($family==='rubric')Rules::rubric($body);else {demand(in_array($body['target_role']??null,['user','assistant'],true),'Etiket grubu seçin: Öğrenci mesajı veya AI yanıtı');if($body['target_role']==='user')demand(in_array($body['topic_scope']??null,['pedagogical','outside','any'],true),'Öğrenci etiketinin konu kapsamını seçin');}
                $parent=$p['parent_id']??null;if($parent){$d=Scope::owned($db,$u,'definitions',$parent);demand($d['owner_id']===$u['id']&&!$d['deleted_at'],'Tanım düzenlenemez',403);}$old=$parent?$db->one('SELECT * FROM definitions WHERE id=?'.($db->sqlite()?'':' FOR UPDATE'),[$parent]):null;demand(!$parent||($old&&$old['family']===$family),'Önceki tanım yok');if($parent)demand(!$db->one('SELECT id FROM definitions WHERE parent_id=?',[$parent]),'Yalnız son sürümden devam edin',409);demand(trim($p['name']??'')!=='','Tanım adı gerekli');
                $db->insert('definitions',['owner_id'=>$u['id'],'id'=>$id,'family'=>$family,'name'=>$p['name'],'version'=>$old?(int)$old['version']+1:1,'parent_id'=>$parent,'body'=>js($body),'archived'=>!empty($p['archived'])?1:0,'created_at'=>now()]);break;
            case 'labels':
                $m=$db->one('SELECT * FROM messages WHERE id=?',[$p['message_id']]);demand((bool)$m,'Mesaj yok');Scope::application($db,$u,$m['app_id']);$review=uid();$db->insert('label_reviews',['id'=>$review,'message_id'=>$m['id'],'actor'=>$u['id'],'reason'=>$reason,'created_at'=>now()]);
                foreach(array_unique($p['labels']??[]) as $label){$definition=Scope::owned($db,$u,'definitions',$label);demand((obj($definition['body'])['target_role']??null)===$m['role'],'Etiket mesajın grubuna uygun değil');demand((bool)$db->one("SELECT id FROM definitions WHERE id=? AND family='label' AND archived=0 AND deleted_at IS NULL",[$label]),'Etiket geçersiz');$db->insert('message_labels',['id'=>uid(),'message_id'=>$m['id'],'definition_id'=>$label,'source'=>'researcher','review_id'=>$review,'actor'=>$u['id'],'reason'=>$reason,'created_at'=>now()]);}break;
            case 'note': Scope::application($db,$u,$p['app_id']);$db->lock($p['app_id']);demand(trim($p['body']??'')!=='','Not metni gerekli');$db->insert('research_notes',['id'=>$id,'app_id'=>$p['app_id'],'actor'=>$u['id'],'body'=>$p['body'],'reason'=>$reason,'created_at'=>now()]);break;
            case 'exclude': Scope::application($db,$u,$id);$db->lock($id);$db->q('UPDATE applications SET excluded=?,exclusion_reason=? WHERE id=?',[(int)(bool)$p['excluded'],$reason,$id]);break;
            case 'resolve_request':
                $r=$db->one('SELECT * FROM ai_requests WHERE id=?',[$id]);demand((bool)$r,'İstek yok');Scope::application($db,$u,$r['app_id']);$a=$db->lock($r['app_id']);demand($r['status']==='running','İstek zaten kapalı');demand(time()-strtotime($r['started_at'])>$this->app->config['ai']['timeout']+60,'Sağlayıcı timeout + 60 s dolmadan kapatılamaz',409);$db->q("UPDATE ai_requests SET status='failed',attempt=?,error='researcher_closed',completed_at=? WHERE id=?",[uid(),now(),$id]);$db->q("UPDATE ai_attempts SET status='failed',error='researcher_closed',completed_at=? WHERE id=?",[now(),$r['attempt']]);if($a['active_request']===$id)$db->q('UPDATE applications SET active_request=NULL WHERE id=?',[$a['id']]);break;
            case 'resolve_analysis':Scope::step($db,$u,$id);
                $s=$db->one('SELECT * FROM analysis_steps WHERE id=?'.($db->sqlite()?'':' FOR UPDATE'),[$id]);demand($s&&$s['status']==='running','Çalışan analiz adımı yok');demand(time()-strtotime($s['created_at'])>$this->app->config['ai']['timeout']+60,'Timeout + 60 s dolmadan kapatılamaz',409);$db->q("UPDATE analysis_steps SET status='failed',error='researcher_closed' WHERE id=?",[$id]);break;
            case 'close_study':throw new Fault('Vaka seçerek veri toplamayı açın veya kapatın',422);
            default:throw new Fault('Bilinmeyen yönetim işlemi',404);
            }
            $db->audit($u['id'],$op,$id,$reason,array_diff_key($p,array_flip(['password','body','metadata','rich_text'])));return ['id'=>$id];
        });
    }
}
