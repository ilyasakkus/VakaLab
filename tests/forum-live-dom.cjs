// Drive the forum's own polling timer against a paginated class discussion.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const {JSDOM} = require(process.env.JSDOM_PATH || 'jsdom');
const forum = fs.readFileSync(require.resolve('../public/assets/forum.js'), 'utf8');

async function testPhase(phase) {
    const dom = new JSDOM('<section></section>', {url:'https://vakalab.test/', runScripts:'outside-only', pretendToBeVisual:true});
    const w = dom.window, host = w.document.querySelector('section');
    w.eval(forum);
    let scheduled, delay, interrupted = false;
    w.setTimeout = (fn, ms) => { scheduled = fn; delay = ms; return 1; };
    w.clearTimeout = () => { scheduled = null; };
    const rows = [], requests = [];
    function addPost(author) {
        const id = String(rows.length + 1).padStart(4, '0');
        rows.push({id, body:'Mesaj ' + id, author, created_at:'2026-12-03T10:00:00Z', parent_id:null});
    }
    for (let i=0; i<105; i++) addPost('Eski katılımcı');
    async function api(op, body, q) {
        assert.equal(op,'forum'); assert.equal(q.phase,phase);
        requests.push(q);
        const start = q.after ? rows.findIndex(row => row.id === q.after) + 1 : 0;
        const end = q.before ? rows.findIndex(row => row.id === q.before) : rows.length;
        const backward = q.latest || q.before;
        const first = backward ? Math.max(0,end-100) : start;
        const posts = rows.slice(first, backward ? end : start+100);
        if (interrupted && start === 205) { interrupted=false; throw new Error('Bağlantı kesildi'); }
        return {posts, can_post:true, can_read:true, has_more:backward ? first>0 : start+100<end,
            previous_after:rows[first-1]?.id || '', next_after:posts.at(-1)?.id || ''};
    }
    const view = w.VakaForum.mount(host,{api,phase,userId:'reader',appId:'attempt'});
    const ids = () => [...host.querySelectorAll('[data-forum-post]')].map(card => card.dataset.forumPost);
    try {
        await view.ready;
        assert.equal(ids().length,100); assert.equal(ids()[0],rows[5].id);
        assert.ok(delay>=3000 && delay<=4000);
        const editor=host.querySelector('textarea');
        editor.value='Yazmaya devam ediyorum'; editor.dispatchEvent(new w.Event('input'));
        for (let i=1; i<=340; i++) addPost('Öğrenci '+i);
        interrupted=true;
        await scheduled();
        assert.equal(ids().length,200);
        await scheduled();
        assert.deepEqual(ids(),rows.slice(5).map(row=>row.id));
        assert.equal(requests.filter(q=>q.after==='0205').length,2);
        assert.equal(host.querySelector('textarea'),editor);
        assert.equal(editor.value,'Yazmaya devam ediyorum');
        const firstCard = host.querySelector('[data-forum-post]');
        await scheduled();
        assert.equal(requests.at(-1).after,rows.at(-1).id);
        assert.equal(host.querySelector('[data-forum-post]'),firstCard);
        await host.querySelector('[data-forum-more]').onclick();
        assert.deepEqual(ids(),rows.map(row=>row.id));
        assert.ok(host.querySelector('[data-forum-more]').hidden);
        Object.defineProperty(w.document,'hidden',{configurable:true,value:true});
        w.document.dispatchEvent(new w.Event('visibilitychange')); assert.equal(scheduled,null);
        addPost('Geri dönüşte');
        Object.defineProperty(w.document,'hidden',{configurable:true,value:false});
        w.document.dispatchEvent(new w.Event('visibilitychange'));
        await view.refresh();
        assert.equal(ids().at(-1),rows.at(-1).id);
        console.log('PASS live '+phase+' forum: 340 incoming messages, multi-page retry, idle polling, draft, history and tab resume');
    } finally { view.destroy(); dom.window.close(); }
}

(async()=>{ for (const phase of ['before','after']) await testPhase(phase); })()
    .catch(error=>{console.error(error);process.exitCode=1;});
