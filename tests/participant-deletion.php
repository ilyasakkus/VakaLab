<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/Seed.php';

$c=require __DIR__.'/../config/example.php';
$c['dsn']='sqlite::memory:';
$db=new Db($c);
Migration::run($db);
Seed::run($db,$c,uid());
$app=new App($db,$c);$admin=new Admin($app);
$researcher=$db->one("SELECT * FROM users WHERE id='test-researcher'");
$student=$db->one("SELECT * FROM users WHERE id='test-student-1'");
$id=$student['id'];
$review=fn($actor,$extra=[])=>$admin->mutate($actor,'delete_participant',['id'=>$id]+$extra);
function denied(callable $action): void {
    try{$action();}catch(Fault $error){return;}
    throw new RuntimeException('Expected the operation to be denied');
}

$assigned=$review($researcher);
demand($assigned['cases']===[],'Assignment alone must not count as participation');
$first=$app->start($student,'test-case-1');
$forum=new Forum($app);
$post=$forum->post($student,$first['id'],['phase'=>'before','key'=>uid(),'body'=>'Katkım'])['post'];
$peer=$db->one("SELECT * FROM users WHERE id='test-student-2'");
$peerApp=$app->start($peer,'test-case-1');
$forum->post($peer,$peerApp['id'],['phase'=>'before','key'=>uid(),'body'=>'İlk görüşüm']);
$reply=$forum->post($peer,$peerApp['id'],['phase'=>'before','key'=>uid(),'parent_id'=>$post['id'],'body'=>'Yanıtım'])['post'];
$updated=$review($researcher,['confirmation'=>$assigned['confirmation']]);
demand(array_column($updated['cases'],'id')===['test-case-1']&&$updated['confirmation']!==$assigned['confirmation'],'A new participation requires a fresh confirmation');
$copy=$db->one('SELECT * FROM applications WHERE id=?',[$first['id']]);$copy['id']=uid();$copy['attempt_no']=2;
$db->insert('applications',$copy);
$app->start($student,'test-case-2');
$admin->mutate($researcher,'assign',['case_id'=>'test-case-1','user_id'=>$id,'active'=>false]);
$summary=$review($researcher);
$caseIds=array_column($summary['cases'],'id');sort($caseIds);
demand($caseIds===['test-case-1','test-case-2']&&count(array_filter(array_column($summary['cases'],'title')))===2,'One title per started case including past assignments');
denied(fn()=>$review($student));
denied(fn()=>$review(array_replace($researcher,['id'=>'different-researcher'])));
denied(fn()=>$admin->mutate($researcher,'delete_participant',['id'=>$researcher['id']]));
demand($db->one('SELECT status FROM users WHERE id=?',[$id])['status']==='active','Opening the dialog must not delete the user');

$confirmed=['confirmation'=>$summary['confirmation']];
demand($review($researcher,$confirmed)['deleted']&&$review($researcher,$confirmed)['deleted'],'Confirmed deletion can be retried');
$deleted=$db->one('SELECT * FROM users WHERE id=?',[$id]);
demand($deleted['status']==='deleted'&&$deleted['login']!==$student['login']&&$deleted['password']===''&&obj($deleted['metadata'])===[],'Credentials and account profile cleared');
demand(!$db->one('SELECT id FROM assignments WHERE user_id=? AND (active=1 OR allow_late=1)',[$id]),'Assignments are closed');
demand((int)$db->one('SELECT COUNT(*) n FROM applications WHERE user_id=?',[$id])['n']===3,'All research attempts are retained');
$posts=array_column($forum->listing($peer,$peerApp['id'],'before')['posts'],null,'id');
demand($posts[$post['id']]['author']==='Silinmiş kullanıcı'&&$posts[$reply['id']]['parent_id']===$post['id'],'Forum thread and peer reply survive account removal');
demand($app->view($researcher,$first['id'])['application']['id']===$first['id'],'Researcher can still open historical work');
demand((int)$db->one("SELECT COUNT(*) n FROM audit WHERE action='delete_participant' AND target=?",[$id])['n']===1,'Deletion audited once');
denied(fn()=>$admin->mutate($researcher,'participant',['id'=>$id,'login'=>$student['login'],'status'=>'active']));
denied(fn()=>$admin->mutate($researcher,'reset_password',['id'=>$id,'password'=>uid()]));
denied(fn()=>$admin->mutate($researcher,'assign',['case_id'=>'test-case-1','user_id'=>$id,'active'=>true]));
denied(fn()=>$app->start($student,'test-case-3'));

$replacement=$admin->mutate($researcher,'participant',['login'=>$student['login'],'password'=>uid()]);
demand($replacement['id']!==$id,'Reused login creates an independent account');
$child=$admin->mutate($researcher,'participant',['role'=>'researcher','login'=>'child-researcher','password'=>uid()]);
$empty=$admin->mutate($researcher,'delete_participant',['id'=>$child['id']]);
demand(!$empty['cases']&&$admin->mutate($researcher,'delete_participant',['id'=>$child['id'],'confirmation'=>$empty['confirmation']])['deleted'],'Managed researcher account with no participation can be removed');
echo "PASS participant deletion: role and ownership, case summary, stale confirmation, repeated attempts, credentials, assignments, history, retry and account reuse.\n";
