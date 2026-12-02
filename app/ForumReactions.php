<?php
declare(strict_types=1);

final class ForumReactions {
    public const VALUE_LABELS=['none'=>'Yok','like'=>'Beğeni','dislike'=>'Beğenmeme','favorite'=>'Favori'];
    public const EMPTY_STATE=['favorite'=>false,'vote'=>'none','likes'=>0,'dislikes'=>0];

    public static function summaries(Db $db,array $postIds,string $viewer): array {
        if(!$postIds)return [];
        $in=implode(',',array_fill(0,count($postIds),'?'));
        $rows=$db->all("SELECT post_id,
            SUM(CASE WHEN vote='like' THEN 1 ELSE 0 END) likes,
            SUM(CASE WHEN vote='dislike' THEN 1 ELSE 0 END) dislikes,
            MAX(CASE WHEN user_id=? THEN favorite ELSE 0 END) mine_favorite,
            MAX(CASE WHEN user_id=? THEN vote END) mine_vote
            FROM forum_reactions WHERE post_id IN ($in) GROUP BY post_id",[$viewer,$viewer,...$postIds]);
        $states=[];
        foreach($rows as $row)$states[$row['post_id']]=['favorite'=>(bool)$row['mine_favorite'],'vote'=>$row['mine_vote']??'none','likes'=>(int)$row['likes'],'dislikes'=>(int)$row['dislikes']];
        return $states;
    }

    // Called inside the same locked transaction as the forum permission and post checks.
    public static function change(Db $db,string $userId,string $appId,string $postId,string $kind,bool $active,string $key): array {
        $prior=$db->one('SELECT post_id,reaction,active FROM forum_reaction_events WHERE app_id=? AND client_key=?',[$appId,$key]);
        if($prior){
            demand($prior['post_id']===$postId && $prior['reaction']===$kind && (bool)$prior['active']===$active,'Bu işlem kimliği farklı bir tepki için kullanılmış.',409);
        }else{
            $row=$db->one('SELECT favorite,vote FROM forum_reactions WHERE post_id=? AND user_id=?',[$postId,$userId]);
            $favorite=(bool)($row['favorite']??false);
            $vote=$row['vote']??'none';
            if($kind==='favorite'){
                $previous=$favorite?'favorite':'none';
                $favorite=$active;
                $next=$favorite?'favorite':'none';
            }else{
                $previous=$vote;
                if($active)$vote=$kind;
                elseif($vote===$kind)$vote='none';
                $next=$vote;
            }
            if($previous!==$next){
                if($row)$db->q('UPDATE forum_reactions SET favorite=?,vote=? WHERE post_id=? AND user_id=?',[(int)$favorite,$vote,$postId,$userId]);
                else $db->insert('forum_reactions',['user_id'=>$userId,'post_id'=>$postId,'favorite'=>(int)$favorite,'vote'=>$vote]);
            }
            // Keep the request key for retries even when another tab already applied the desired state.
            $sequence=1+(int)$db->one('SELECT MAX(post_sequence) n FROM forum_reaction_events WHERE post_id=?',[$postId])['n'];
            $db->insert('forum_reaction_events',['id'=>uid(),'post_sequence'=>$sequence,'app_id'=>$appId,'post_id'=>$postId,'user_id'=>$userId,'client_key'=>$key,'reaction'=>$kind,'active'=>(int)$active,'previous_value'=>$previous,'new_value'=>$next,'created_at'=>now()]);
        }
        return self::summaries($db,[$postId],$userId)[$postId]??self::EMPTY_STATE;
    }

    public static function export(Db $db,array $appIds,array $filters,bool $coded): array {
        $rows=[];
        foreach(array_chunk($appIds,200) as $ids){
            $in=implode(',',array_fill(0,count($ids),'?'));
            $sql="SELECT e.id,e.app_id,e.user_id,e.post_id,e.post_sequence,e.reaction,e.previous_value,e.new_value,e.created_at,
                p.user_id target_user_id,p.app_id target_app_id,f.case_id,f.phase,a.attempt_no
                FROM forum_reaction_events e JOIN applications a ON a.id=e.app_id
                JOIN forum_posts p ON p.id=e.post_id JOIN case_forums f ON f.id=p.forum_id
                JOIN applications target ON target.id=p.app_id JOIN users author ON author.id=p.user_id
                WHERE e.app_id IN ($in) AND e.previous_value<>e.new_value";
            if(empty($filters['include_test']))$sql.=' AND author.test=0';
            if(empty($filters['include_excluded']))$sql.=' AND target.excluded=0';
            foreach($db->all($sql.' ORDER BY e.created_at,e.post_id,e.post_sequence',$ids) as $row){
                if($coded){
                    $row['user_id']=ResearchExport::participant($row['user_id']);
                    $row['target_user_id']=ResearchExport::participant($row['target_user_id']);
                }
                $rows[]=$row;
            }
        }
        if(count($appIds)>200)usort($rows,fn($a,$b)=>[$a['created_at'],$a['post_id'],(int)$a['post_sequence']]<=>[$b['created_at'],$b['post_id'],(int)$b['post_sequence']]);
        return $rows;
    }
}
