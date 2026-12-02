'use strict';
(function(root){
    const esc=text=>String(text??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const object=value=>{if(value&&typeof value==='object')return value;try{return JSON.parse(value||'{}');}catch{return {};}};
    const isForum=v=>object(v.application.draft).response_mode==='forum'||(v.snapshots||[]).some(s=>object(s.body).response_mode==='forum');
    const sections=v=>({materials:'Ders kaynakları',quiz:'Ön hazırlık quizi',case:'Vaka metni',profile:'Vaka profili',initial:isForum(v)?'Genel Tartışma Forumu (Önce)':'Başlangıç değerlendirmesi',ai:'Bireysel AI sohbeti',final:isForum(v)?'Genel Tartışma Forumu (Sonra)':'Nihai değerlendirme',evaluation:'Nihai değerlendirme',reflection:'Yansıtma',confirm:'Son teslim'});
    const time=value=>value?`<time datetime="${esc(value)}">${esc(new Date(value).toLocaleString('tr-TR',{timeZone:typeof me!=='undefined'?me.config?.timezone||'Europe/Istanbul':'Europe/Istanbul'}))}</time>`:'Henüz kesinleşmedi';
    const body=post=>{const doc=object(post.rich_text),html=root.VakaEditor?.render(doc);return html||'<p>'+esc(post.body).replace(/\n/g,'<br>')+'</p>';};
    function postHtml(post,received=false){
        return `<article class="research-forum-post" id="research-forum-post-${esc(post.id)}"><div class="toolbar"><strong>${received?esc(post.author)+' → '+esc(post.parent_author):post.parent_id?'Yanıt → '+esc(post.parent_author||'Önceki mesaj'):'Bağımsız mesaj'}</strong><span>${time(post.created_at)}</span></div><p class="muted">${post.icap_state?'<span class="pill">ICAP: '+esc(post.icap_state.icap_code||({conflict:'Çatışma',pending_consensus:'Uzlaşı bekliyor'}[post.icap_state.coding_status]||'Kodlanmadı'))+'</span> · ':''}Deneme ${esc(post.attempt_no||1)}${post.captured?' · Kesinleşmiş kayıtta yer alıyor':''}</p>${post.parent_id?`<details class="forum-parent-context"><summary>Yanıt verilen mesaj · ${esc(post.parent_author||'Öğrenci')}</summary><div class="prose">${esc(post.parent_body||'Mesaj içeriğini ortak forumdan inceleyebilirsiniz.')}</div></details>`:''}<div class="forum-post-body">${body(post)}</div><button type="button" class="secondary" data-icap-post="${esc(post.id)}">ICAP kodla / Geçmiş</button><details class="process-technical"><summary>Mesaj bağlantısı ve kaynak</summary><p>Mesaj: ${esc(post.id)}<br>Yanıt verilen mesaj: ${esc(post.parent_id||'Yok')}<br>Çalışma: ${esc(post.app_id)}<br>Vaka sürümü: ${esc(post.version_id||'—')}</p></details></article>`;
    }
    const reactionValues={none:'Yok',favorite:'Favori',like:'Beğeni',dislike:'Beğenmeme'};
    function reactionChange(event){return reactionValues[event.previous_value]+' → '+reactionValues[event.new_value];}
    function reactionHistory(rows=[]){
        return `<details class="research-reactions"><summary>Verilen ve alınan mesaj tepkileri (${rows.length})</summary>
            ${rows.length?`<ul>${rows.map(r=>`<li>${time(r.created_at)} · <b>${esc(r.actor_name)}</b> → ${esc(r.author_name)}
                <p>${esc(reactionChange(r))}</p>
                <p>${esc(r.excerpt)}</p><small>Mesaj kimliği · ${esc(r.post_id)}</small></li>`).join('')}</ul>`:'<p>Bu aşamada kayıtlı tepki yok.</p>'}</details>`;
    }
    function personalHtml(v){
        const stages=v.forum_activity;if(!stages||(!isForum(v)&&!Object.values(stages).some(s=>s.own_posts.length||s.received_replies.length)))return '';
        return `<details data-process-panel="forum-contributions" ${isForum(v)?'open':''}><summary>Öğrencinin forum katkıları ve yanıt ilişkileri</summary><p>Bu denemedeki öğrencinin kendi mesajları ile bu mesajlara gelen doğrudan yanıtlar gösterilir. Tüm sınıfın tartışması alttaki ortak forum alanındadır.</p><div class="research-forum-grid">${['before','after'].map(phase=>{const s=stages[phase],n=s.statistics;return `<section class="research-forum-stage" data-research-phase="${phase}"><h3>${esc(s.title)}</h3><ol class="research-forum-questions">${s.questions.map(q=>`<li>${esc(q)}</li>`).join('')}</ol><dl class="research-forum-stats"><div><dt>Kendi mesajı</dt><dd>${n.posts}</dd></div><div><dt>Bağımsız mesaj</dt><dd>${n.root_posts}</dd></div><div><dt>Akranına yanıt</dt><dd>${n.peer_replies_sent}</dd></div><div><dt>Akranından yanıt</dt><dd>${n.peer_replies_received}</dd></div><div><dt>Etkileşilen kişi</dt><dd>${n.peers}</dd></div></dl><p>Kesinleşme: ${time(s.snapshot_at)}</p>${s.own_posts.map(p=>postHtml({...p,icap_state:v.research?.post_codes?.[p.id]||{coding_status:'uncoded'}})).join('')||'<p class="empty">Bu denemede paylaşılmış mesaj yok.</p>'}<details><summary>Öğrenciye gelen yanıtlar (${s.received_replies.length})</summary>${s.received_replies.map(p=>postHtml({...p,icap_state:v.research?.post_codes?.[p.id]||{coding_status:'uncoded'}},true)).join('')||'<p>Bu denemedeki mesajlara henüz akran yanıtı yok.</p>'}</details>${reactionHistory(s.reaction_events)}</section>`;}).join('')}</div><p class="muted">Yanıt ilişkileri açık mesaj bağlantılarına dayanır. Okuma, dikkat veya görüş değişimi kendiliğinden çıkarılmaz; öğrencinin kendine verdiği yanıtlar akran etkileşimi sayısına eklenmez.</p></details>`;
    }
    function confirmedHtml(v){
        if(!isForum(v))return '';
        return `<details class="research-forum-snapshots"><summary>Kesinleşme anındaki katkı metinleri</summary>${['initial','submit'].map(kind=>{const s=(v.snapshots||[]).find(s=>s.kind===kind),data=object(s?.body);return `<section><h4>${kind==='initial'?'Genel Tartışma Forumu (Önce)':'Genel Tartışma Forumu (Sonra)'}</h4><p>${time(s?.created_at)}</p>${Array.isArray(data.forum_posts)?data.forum_posts.map(p=>`<article class="process-entry"><p>${time(p.created_at)}${p.parent_id?' · Bir mesaja yanıt':''}</p><div class="forum-post-body">${body(p)}</div></article>`).join('')||'<p>Kesinleşmiş katkı yok.</p>':s?'<p>Önceki bireysel form düzeninde kesinleştirilmiş kayıt; eski yanıtlar aşağıda korunur.</p>'+['problem','decision','reason','final_decision','final_reason'].filter(k=>data[k]).map(k=>`<p class="prose">${esc(data[k])}</p>`).join(''):'<p>Bu aşama henüz kesinleşmedi.</p>'}</section>`;}).join('')}</details>`;
    }
    function eventRows(v){
        const server=(v.server_events||[]).filter(e=>['forum_post','initial','submit'].includes(e.action)),confirmed=new Set(server.filter(e=>e.action!=='forum_post').map(e=>e.action));
        const postIds=new Set(server.filter(e=>e.action==='forum_post').map(e=>object(e.detail).post_id));
        const rows=(v.events||[]).filter(e=>!(e.type==='forum_posted'&&postIds.has(object(e.payload).post_id))&&!(e.type==='workflow_confirmed'&&confirmed.has(object(e.payload).kind)));
        for(const e of server){const p=object(e.detail),post=(v.forum_posts||[]).find(post=>post.id===p.post_id),section=e.action==='forum_post'?(p.phase==='before'?'initial':'final'):e.action==='initial'?'initial':'confirm';
            const name=e.action==='forum_post'?(p.parent_id?'Forumda yanıt paylaşıldı':'Forumda yeni mesaj paylaşıldı')+' ('+(p.phase==='before'?'Önce':'Sonra')+')':e.action==='initial'?(isForum(v)?'AI öncesi tartışma tamamlandı':'Başlangıç kesinleştirildi'):'Son teslim yapıldı';
            rows.push({...e,type:'server_'+e.action,type_tr:name,section,section_tr:sections(v)[section],event_category:'Sunucu kaydı',event_description:e.action==='forum_post'?(post?.parent_author?'Yanıt verilen kişi: '+post.parent_author+'. ':'')+'Mesaj veritabanına kaydedildi.':'Kesinleşme sunucuda kaydedildi.',client_at:e.created_at,received_at:e.created_at,payload:p,source:'server',quality:'server_confirmed'});
        }
        for(const stage of Object.values(v.forum_activity||{})){
            for(const e of stage.reaction_events||[]){
                if(e.app_id!==v.application.id)continue;
                const section=e.phase==='before'?'initial':'final';
                rows.push({id:e.id,type:'server_forum_reaction',type_tr:'Forum tepkisi · '+reactionChange(e),section,section_tr:sections(v)[section],
                    event_category:'Sunucu kaydı',event_description:e.author_name+' adlı öğrencinin mesajı · '+e.post_id,
                    client_at:e.created_at,received_at:e.created_at,payload:{phase:e.phase,post_id:e.post_id,post_sequence:e.post_sequence,
                    target_user_id:e.author_id,previous_value:e.previous_value,new_value:e.new_value},source:'server',quality:'server_confirmed'});
            }
        }
        return rows.sort((a,b)=>String(a.received_at).localeCompare(String(b.received_at))||Number(a.client_seq||0)-Number(b.client_seq||0)||String(a.id).localeCompare(String(b.id)));
    }
    const api={isForum,sections,personalHtml,confirmedHtml,eventRows,postHtml};root.VakaResearchForum=api;if(typeof module!=='undefined'&&module.exports)module.exports=api;
})(typeof globalThis!=='undefined'?globalThis:this);
