'use strict';
(function(root){
    const escape=text=>String(text??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const label=phase=>phase==='before'?'Önce':'Sonra';
    const questions={before:['Bu vakadaki temel problemi nasıl değerlendiriyorsunuz?','Kararınız nedir?','Bu kararı neden veriyorsunuz?'],after:['Nihai kararınız nedir?']};
    const questionHtml=phase=>'<div class="forum-questions" aria-label="Tartışma soruları"><p class="eyebrow">'+(phase==='before'?'Tartışmayı bu sorular üzerinden yürütün':'Nihai görüşünüzü bu soru üzerinden tartışın')+'</p><ol>'+questions[phase].map(question=>'<li><h4>'+escape(question)+'</h4></li>').join('')+'</ol></div>';
    function hasDraft(userId,appId,phase,storage=root.sessionStorage){try{return !!JSON.parse(storage.getItem(`vakalab:forum:${userId}:${appId}:${phase}`)||'null')?.body?.trim();}catch{return false;}}
    function threadRows(posts){
        const byId=new Map(posts.map(post=>[post.id,post])),children=new Map(),seen=new Set(),rows=[];
        for(const post of posts){const parent=post.parent_id&&byId.has(post.parent_id)?post.parent_id:null;if(!children.has(parent))children.set(parent,[]);children.get(parent).push(post);}
        const visit=(post,depth)=>{if(seen.has(post.id))return;seen.add(post.id);rows.push({post,depth:Math.min(depth,6)});for(const child of children.get(post.id)||[])visit(child,depth+1);};
        for(const post of children.get(null)||[])visit(post,0);for(const post of posts)visit(post,0);return rows;
    }
    const reactionLabels={like:'Beğen',dislike:'Beğenme',favorite:'Favori'};
    const thumb='<path d="M7 10v10H3V10h4Zm0 1 5-7c.6-.8 2-.5 2.2.5.3 1.5-.3 3.4-.8 5H19a2 2 0 0 1 2 2.4l-1.4 6.5a2 2 0 0 1-2 1.6h-6.2L7 18.8"/>';
    const iconPaths={
        like:thumb,dislike:'<g transform="rotate(180 12 12)">'+thumb+'</g>',
        favorite:'<path d="m12 3 2.8 5.7 6.3.9-4.5 4.5 1.1 6.3-5.7-3-5.7 3 1.1-6.3L3 9.6l6.2-.9L12 3Z"/>',
        reply:'<path d="m9 5-6 6 6 6m-6-6h9c5 0 8 2 9 7"/>'
    };
    const icon=kind=>`<svg class="forum-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${iconPaths[kind]}</svg>`;
    function reactionButtons(post,enabled){
        const state=post.reactions||{};
        return Object.entries(reactionLabels).map(([kind,label])=>{
            const selected=kind==='favorite'?!!state.favorite:state.vote===kind;
            const count=kind==='favorite'?'':String(Number(state[kind==='like'?'likes':'dislikes'])||0);
            const tooltip=count?`${label} · ${count}`:label;
            return `<button type="button" class="forum-reaction" data-reaction="${kind}" data-tooltip="${tooltip}" aria-label="${tooltip}" aria-pressed="${selected}" ${enabled?'':'disabled'}>${icon(kind)}</button>`;
        }).join('');
    }
    const dateFormat=new Intl.DateTimeFormat('tr-TR',{dateStyle:'short',timeStyle:'short',timeZone:'Europe/Istanbul'});
    function postHtml(posts,canPost,editor,highlightUser){
        const byId=new Map(posts.map(post=>[post.id,post]));
        return threadRows(posts).map(({post,depth})=>{
            const parent=byId.get(post.parent_id);let time='';try{time=dateFormat.format(new Date(post.created_at));}catch{time='—';}
            const rich=post.rich_text&&editor?.render(post.rich_text),body=rich||'<p>'+escape(post.body).replace(/\n/g,'<br>')+'</p>';
            const id=escape(post.id);
            return `<article class="forum-post ${depth?'is-reply':''} ${post.author_id===highlightUser?'is-selected-student':''}" data-forum-post="${id}" data-depth="${depth}">
                <div class="forum-post-heading"><strong>${escape(post.author||'Öğrenci')}${post.is_own?' <span class="forum-own">Siz</span>':''}</strong><time datetime="${escape(post.created_at)}">${escape(time)}</time></div>
                ${post.parent_id?`<p class="forum-parent">${parent?'<b>'+escape(parent.author)+'</b> adlı kişinin mesajına yanıt: '+escape(Array.from(parent.body).slice(0,140).join('')):'Önceki bir mesaja yanıt'}</p>`:''}
                <div class="forum-message" id="forum-message-${id}"><div class="forum-post-body">${body}</div></div>
                <div class="forum-post-footer">
                    <button type="button" class="forum-expand" data-expand-post aria-controls="forum-message-${id}" aria-expanded="false" hidden>Devamını göster</button>
                    <div class="forum-post-actions">
                        <button type="button" class="forum-reply" data-reply-id="${id}" ${canPost?'':'disabled'}>${icon('reply')}Yanıtla</button>
                        <div class="forum-reactions" role="group" aria-label="Mesaj tepkileri">${reactionButtons(post,canPost)}</div>
                    </div>
                </div></article>`;
        }).join('')||'<p class="empty">Henüz mesaj yok. İlk görüşünüzü paylaşabilirsiniz.</p>';
    }
    function mount(host,options){
        const {api,appId,phase,userId,editor=root.VakaEditor,highlightUser=null}=options;
        const key=`vakalab:forum:${userId}:${appId}:${phase}`,store=options.storage||root.sessionStorage;
        let draft={body:'',rich_text:null,parent_id:null,key:root.crypto.randomUUID()};
        try{const saved=JSON.parse(store.getItem(key)||'null');if(saved&&typeof saved.body==='string')draft={...draft,...saved};}catch{}
        let opened=false,posts=[],cursor='',oldest='',previousAfter='',hasOlder=false,canPost=false,canRead=false,posting=false,destroyed=false,timer,quill,rendered='';
        const pendingReactions=new Set();
        let pendingRefresh=null,lastReactionCheck=0,failedPolls=0,controlsEnabled=false;
        const exposed=new Set(),exposureTimers=new Map();let observer=null;
        const title='Genel Tartışma Forumu ('+label(phase)+')';
        host.classList.add('case-forum');host.dataset.forumPhase=phase;
        host.innerHTML=`<div class="forum-heading"><div><span class="eyebrow">Vaka arkadaşlarıyla tartışma</span><h3>${title}</h3></div><button type="button" class="secondary" data-forum-refresh>Yenile</button></div><p class="muted">${phase==='before'?'Bireysel AI sohbetinden önce bu vakaya ilişkin görüşlerinizi paylaşın. Bu aşamayı tamamlayıp AI sohbetine geçtikten sonra bu alana yeni mesaj yazamazsınız.':'Bireysel AI sohbetinin ardından bu vakaya ilişkin görüşlerinizi arkadaşlarınızla paylaşın.'} Birden fazla mesaj yazabilir ve bir mesaja yanıt verebilirsiniz. Gerçek çocukların veya okulların kimliğini belirleyen bilgi paylaşmayın.</p>${questionHtml(phase)}<p class="forum-permission" role="status"></p><p class="forum-count muted"></p><div class="forum-error" role="alert" hidden></div><div class="forum-feed" aria-label="${title} mesajları"></div><button type="button" class="secondary" data-forum-more hidden>Daha eski mesajları yükle</button><div class="forum-composer" hidden><div class="forum-reply-target" hidden></div><label for="forum_body_${phase}">${phase==='after'?'Nihai görüşünüz / yanıtınız':'Görüşünüz / yanıtınız'}</label><textarea id="forum_body_${phase}"></textarea><div class="row spaced"><button type="button" data-forum-send>Mesajı paylaş</button><button type="button" class="secondary" data-forum-clear>Taslağı temizle</button><span class="muted forum-draft-status"></span></div></div>`;
        const find=selector=>host.querySelector(selector),feed=find('.forum-feed'),error=find('.forum-error'),source=find('textarea'),composer=find('.forum-composer'),replyTarget=find('.forum-reply-target'),send=find('[data-forum-send]');
        const expanded=new Set();
        const previewHeight=body=>Math.ceil(8*parseFloat(root.getComputedStyle(body).lineHeight));
        function fitMessage(body,height=body.getBoundingClientRect().height,limit=previewHeight(body)){
            const message=body.parentElement,card=message.closest('[data-forum-post]');
            const long=height>limit+1;
            const open=expanded.has(card.dataset.forumPost),folded=long&&!open;
            message.classList.toggle('is-folded',folded);
            message.style.maxHeight=folded?limit+'px':'';
            const toggle=card.querySelector('[data-expand-post]');
            toggle.hidden=!long;
            toggle.setAttribute('aria-expanded',String(long&&open));
            toggle.textContent=open?'Daha az göster':'Devamını göster';
        }
        // Measure the full text inside the clipped wrapper so wrapping, lists and zoom are respected.
        const sizeObserver=typeof root.ResizeObserver==='function'?new root.ResizeObserver(entries=>{
            for(const {target,contentRect} of entries)if(feed.contains(target))fitMessage(target,contentRect?.height);
        }):null;
        function toggleExpansion(card){
            const id=card.dataset.forumPost;
            if(expanded.has(id))expanded.delete(id);else expanded.add(id);
            fitMessage(card.querySelector('.forum-post-body'));
        }
        feed.addEventListener('click',e=>{
            const toggle=e.target.closest?.('[data-expand-post]');
            if(toggle)toggleExpansion(toggle.closest('[data-forum-post]'));
        });
        feed.addEventListener('focusin',e=>{
            const folded=e.target.closest?.('.forum-message.is-folded');
            if(folded)toggleExpansion(folded.closest('[data-forum-post]'));
        });
        const clearExposure=()=>{for(const timer of exposureTimers.values())root.clearTimeout(timer);exposureTimers.clear();};
        const visible=node=>{if(root.document.hidden||!root.document.hasFocus())return false;const a=node.getBoundingClientRect(),b=feed.getBoundingClientRect();return Math.min(a.bottom,b.bottom,root.innerHeight)-Math.max(a.top,b.top,0)>=40;};
        const observePosts=()=>{if(!observer)return;clearExposure();observer.disconnect();for(const node of feed.querySelectorAll('[data-forum-post]'))if(!exposed.has(node.dataset.forumPost))observer.observe(node);};
        if(typeof root.IntersectionObserver==='function'&&options.onInteraction)observer=new root.IntersectionObserver(entries=>{for(const entry of entries){const node=entry.target,id=node.dataset.forumPost;if(!entry.isIntersecting||!visible(node)){root.clearTimeout(exposureTimers.get(id));exposureTimers.delete(id);continue;}if(exposed.has(id)||exposureTimers.has(id))continue;exposureTimers.set(id,root.setTimeout(()=>{exposureTimers.delete(id);if(destroyed||!node.isConnected||!visible(node))return;exposed.add(id);observer.unobserve(node);const post=posts.find(p=>p.id===id);options.onInteraction?.('forum_message_visible',{phase,post_id:id,author_id:post?.author_id,visible_ms:1000,visibility_basis:'partial_card_min_40px',is_own:!!post?.is_own});},1000));}},{root:feed,threshold:0});
        const exposurePresence=()=>{clearExposure();if(!root.document.hidden&&root.document.hasFocus())observePosts();};
        root.document.addEventListener('visibilitychange',exposurePresence);root.addEventListener('focus',exposurePresence);root.addEventListener('blur',clearExposure);
        source.value=draft.body;
        const persist=(renew=false)=>{if(renew)draft.key=root.crypto.randomUUID();if(draft.body.trim()||draft.parent_id)store.setItem(key,JSON.stringify(draft));else store.removeItem(key);};
        const showError=message=>{if(destroyed)return;error.textContent=message;error.hidden=!message;};
        const canWrite=()=>canPost&&!posting&&!options.readOnly?.();
        const updateControls=()=>{
            if(destroyed)return;const enabled=canWrite();
            controlsEnabled=enabled;
            composer.hidden=!canPost&&(!canRead||!draft.body.trim());source.disabled=!enabled;if(quill){quill.enable(enabled);quill.root.setAttribute('aria-readonly',String(!enabled));}
            send.disabled=!enabled||!draft.body.trim();send.textContent=posting?'Paylaşılıyor…':'Mesajı paylaş';
            find('[data-forum-clear]').disabled=posting;
            find('.forum-draft-status').textContent=draft.body.trim()?'Gönderilmemiş taslak bu sekmede korunuyor.':'';
            const parent=posts.find(post=>post.id===draft.parent_id);replyTarget.hidden=!draft.parent_id;
            replyTarget.innerHTML=draft.parent_id?`<span><b>${escape(parent?.author||'Seçilen mesaj')}</b> adlı kişiye yanıt yazıyorsunuz.</span> <button type="button" class="secondary" data-cancel-reply>Yanıtı iptal et</button>`:'';
            const cancel=find('[data-cancel-reply]');if(cancel)cancel.onclick=()=>{draft.parent_id=null;persist(true);options.onInteraction?.('forum_reply_cancelled',{phase});updateControls();};
            feed.querySelectorAll('[data-reply-id]').forEach(button=>button.disabled=!enabled);
            feed.querySelectorAll('[data-reaction]').forEach(button=>button.disabled=!enabled||pendingReactions.has(button.closest('[data-forum-post]').dataset.forumPost));
        };
        const ensureEditor=()=>{
            if(!quill&&editor?.mount&&(canPost||(canRead&&draft.body.trim())))quill=editor.mount(source,{delta:draft.rich_text,onChange:delta=>{draft.rich_text=delta;},onError:e=>showError(e.message)});
        };
        const draw=(history=false)=>{
            if(destroyed)return;
            const top=feed.scrollTop,wasAtEnd=feed.scrollHeight-feed.clientHeight-top<20;
            const html=postHtml(posts,canPost&&!posting,editor,highlightUser);
            if(rendered!==html){
                const follow=!history&&wasAtEnd;
                const feedTop=feed.getBoundingClientRect().top;
                const anchor=follow?null:Array.from(feed.children).find(card=>card.dataset.forumPost&&card.getBoundingClientRect().bottom>feedTop);
                const anchorTop=anchor?.getBoundingClientRect().top;
                feed.hidden=!canRead;
                rendered=html;sizeObserver?.disconnect();feed.innerHTML=html;editor?.decorate?.(feed);
                if(sizeObserver){
                    const sizes=Array.from(feed.querySelectorAll('.forum-post-body'),body=>({body,height:body.getBoundingClientRect().height,limit:previewHeight(body)}));
                    for(const {body,height,limit} of sizes){fitMessage(body,height,limit);sizeObserver.observe(body);}
                }
                if(follow)feed.scrollTop=feed.scrollHeight;
                else if(anchor){
                    const same=Array.from(feed.children).find(card=>card.dataset.forumPost===anchor.dataset.forumPost);
                    if(same)feed.scrollTop+=same.getBoundingClientRect().top-anchorTop;
                }
                observePosts();
            }
            feed.hidden=!canRead;find('.forum-count').textContent=canRead?`${posts.length}${hasOlder?'+':''} mesaj`:'';find('[data-forum-more]').hidden=!hasOlder||!canRead;
            ensureEditor();updateControls();
        };
        const merge=rows=>{const existing=new Map(posts.map(post=>[post.id,post]));for(const post of rows)existing.set(post.id,{...existing.get(post.id),...post});posts=[...existing.values()].sort((a,b)=>a.created_at.localeCompare(b.created_at)||a.id.localeCompare(b.id));};
        const load=async(reset,history)=>{
            if(history&&!hasOlder)return;
            const latest=!cursor&&!history;
            const revisit=!history&&(reset||Date.now()-lastReactionCheck>=20000);
            // On a normal poll only fetch posts beyond the last confirmed server cursor.
            // Occasionally re-read the recent page to pick up other students’ votes.
            let after=cursor;
            if(revisit)after=!reset&&posts.length>100?posts[posts.length-101].id:previousAfter;
            let query=history?{before:oldest}:latest?{latest:1}:after?{after}:{};
            let changed=false,lastDraw=Date.now();
            try{
                for(;;){
                    const data=await api('forum',undefined,{app_id:appId,phase,...query});
                    if(destroyed)return;
                    changed=changed||canRead!==data.can_read||canPost!==data.can_post||!rendered;
                    canRead=data.can_read;canPost=data.can_post;
                    find('.forum-permission').textContent=data.reason||'';
                    if(!canRead){
                        posts=[];cursor='';oldest='';previousAfter='';hasOlder=false;
                        if(data.first_post_required&&draft.parent_id){draft.parent_id=null;persist(true);}
                    }else{
                        if(latest||history){
                            oldest=data.posts[0]?.id||oldest;
                            previousAfter=data.previous_after||'';hasOlder=!!data.has_more;
                        }
                        if(data.posts.length){
                            merge(data.posts);changed=true;
                        }
                    }
                    options.onState?.(data);
                    if(!opened&&(canRead||canPost)){
                        opened=true;options.onInteraction?.('forum_open',{phase,discussion_visible:canRead,visibility_observer_available:!!observer});
                    }
                    if(!canRead||history)break;
                    const next=data.next_after||data.posts.at(-1)?.id;
                    if(!next||next===query.after)break;
                    // While replaying older rows, the local cursor must not move backwards if a page fails.
                    if(!revisit||latest||!data.has_more)cursor=next;
                    if(latest||!data.has_more)break;
                    if(changed&&Date.now()-lastDraw>=250){
                        draw();changed=false;lastDraw=Date.now();
                    }
                    query={after:next};
                }
                if(revisit)lastReactionCheck=Date.now();
                failedPolls=0;showError('');
            }catch(e){
                if(destroyed)return;
                failedPolls=Math.min(failedPolls+1,3);
                showError(e.message);
            }
            if(changed||history)draw(history);
            else if(controlsEnabled!==canWrite())updateControls();
        };
        const schedulePoll=()=>{
            root.clearTimeout(timer);
            if(destroyed||root.document.hidden)return;
            const interval=options.pollMs||(canRead?3000:12000);
            timer=root.setTimeout(()=>refresh(),interval*2**failedPolls*(1+Math.random()/3));
        };
        const refresh=(reset=false,history=false)=>{
            if(destroyed)return Promise.resolve();
            if(pendingRefresh)return reset||history?pendingRefresh.then(()=>refresh(reset,history)):pendingRefresh;
            root.clearTimeout(timer);
            pendingRefresh=load(reset,history).finally(()=>{pendingRefresh=null;schedulePoll();});
            return pendingRefresh;
        };
        const resume=()=>{
            root.clearTimeout(timer);
            if(!root.document.hidden)refresh();
        };
        root.document.addEventListener('visibilitychange',resume);
        root.addEventListener('online',resume);
        source.addEventListener('input',()=>{if(destroyed)return;draft.body=source.value;if(!editor?.has?.(source))draft.rich_text=null;persist(true);options.onInteraction?.('forum_draft_changed',{phase,field:'forum_body_'+phase,characters:Array.from(draft.body).length,parent_id:draft.parent_id},true);updateControls();});
        source.onfocus=()=>options.onInteraction?.('forum_focus',{phase,field:'forum_body_'+phase});
        feed.addEventListener('click',event=>{const button=event.target.closest?.('[data-reply-id]');if(!button||!canPost||posting||options.readOnly?.())return;draft.parent_id=button.dataset.replyId;persist(true);options.onInteraction?.('forum_reply_selected',{phase,parent_id:draft.parent_id});updateControls();editor?.focus?.(source);composer.scrollIntoView?.({block:'nearest'});});
        feed.addEventListener('click',async event=>{
            const button=event.target.closest?.('[data-reaction]');
            if(!button||button.disabled||!canRead||!canPost||options.readOnly?.())return;
            const id=button.closest('[data-forum-post]').dataset.forumPost,kind=button.dataset.reaction;
            if(pendingReactions.has(id))return;
            const active=button.getAttribute('aria-pressed')!=='true';
            pendingReactions.add(id);updateControls();showError('');
            try{
                const result=await api('forum_reaction',{app_id:appId,phase,post_id:id,reaction:kind,active,key:root.crypto.randomUUID()});
                if(pendingRefresh)await pendingRefresh;
                const post=posts.find(p=>p.id===id);
                if(!destroyed&&post)post.reactions=result.reactions;
            }catch(e){await refresh(true);showError(e.message);}
            finally{
                pendingReactions.delete(id);
                if(!destroyed){
                    const restoreFocus=root.document.activeElement===button||root.document.activeElement===root.document.body;
                    draw();
                    if(restoreFocus)Array.from(feed.querySelectorAll('[data-forum-post]')).find(el=>el.dataset.forumPost===id)?.querySelector('[data-reaction="'+kind+'"]')?.focus({preventScroll:true});
                }
            }
        });
        find('[data-forum-refresh]').onclick=()=>refresh(true);find('[data-forum-more]').onclick=()=>refresh(false,true);
        find('[data-forum-clear]').onclick=async()=>{if(posting)return;if(draft.body.trim()&&options.confirm&&!(await options.confirm('Gönderilmemiş forum taslağı temizlensin mi?')))return;draft={body:'',rich_text:null,parent_id:null,key:root.crypto.randomUUID()};store.removeItem(key);source.value='';if(quill)editor.setText(source,'');options.onInteraction?.('forum_draft_changed',{phase,field:'forum_body_'+phase,characters:0,cleared:true});updateControls();};
        send.onclick=async()=>{
            if(posting||!canPost||options.readOnly?.()||!draft.body.trim())return;
            if(Array.from(draft.body).length>8000){showError('Mesajınız en fazla 8.000 karakter olabilir.');return;}
            const payload={app_id:appId,phase,body:draft.body,rich_text:draft.rich_text,parent_id:draft.parent_id,key:draft.key};posting=true;persist();showError('');draw();
            try{
                const result=await api('forum_post',payload);
                // A late response must not remove a newer draft opened in the same tab.
                let saved;try{saved=JSON.parse(store.getItem(key)||'null');}catch{}
                if(saved?.key===payload.key)store.removeItem(key);
                if(destroyed)return;
                const firstShare=!canRead;
                merge([result.post]);draft={body:'',rich_text:null,parent_id:null,key:root.crypto.randomUUID()};source.value='';if(quill)editor.setText(source,'');
                options.onPost?.(result.post);await refresh(firstShare);
            }catch(e){showError(e.message+' Mesaj taslağınız korunuyor.');}
            finally{posting=false;if(!destroyed)draw();}
        };
        const ready=refresh();
        return {ready,phase,refresh,hasDraft:()=>!!draft.body.trim()||posting,focus:()=>editor?.focus?.(source),destroy(){if(destroyed)return;persist();destroyed=true;root.clearTimeout(timer);root.document.removeEventListener('visibilitychange',resume);root.removeEventListener('online',resume);clearExposure();observer?.disconnect();sizeObserver?.disconnect();root.document.removeEventListener('visibilitychange',exposurePresence);root.removeEventListener('focus',exposurePresence);root.removeEventListener('blur',clearExposure);editor?.unmount?.(source);}};
    }
    const forum={mount,hasDraft,threadRows,postHtml};if(typeof module!=='undefined'&&module.exports)module.exports=forum;if(root)root.VakaForum=forum;
})(typeof globalThis!=='undefined'?globalThis:this);
