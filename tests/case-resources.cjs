// Exercise the authoring dialog and the same resource tabs rendered in a student's case.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const {JSDOM}=require(process.env.JSDOM_PATH||'jsdom');
const dom=new JSDOM('<main id="root"></main><div id="notice"></div>',{url:'https://vakalab.test/',runScripts:'outside-only'});
const w=dom.window,run=s=>vm.runInContext(s,dom.getInternalVMContext()),find=s=>w.document.querySelector(s);
w.HTMLDialogElement.prototype.showModal=function(){this.open=true;};
w.HTMLDialogElement.prototype.close=function(){this.dispatchEvent(new w.Event('close'));};
w.HTMLElement.prototype.scrollIntoView=function(){};
for(const file of ['process.js','researcher.js','app.js']){
    const source=fs.readFileSync(require.resolve('../public/assets/'+file),'utf8');
    run(source.replace(/init\(\)\.catch\(e=>notify\(e\.message\)\);\s*$/,''));
}
(async()=>{
    run("dash={definitions:[]};adminHome=async()=>{};csrf='test-token';");
    let request;
    w.fetch=async(url,options)=>{request={url,...options};return {ok:true,json:async()=>({data:{}})};};
    w.caseData={id:'case',title:'Okuma',body:'Vaka metni',status:'active',materials:JSON.stringify({
        video_url:'https://example.org/ders',video_title:'Ders kaydı',
        items:[{id:'word',title:'Çalışma formu',file_id:'word-id',filename:'Form.docx',mime:'application/vnd.openxmlformats-officedocument.wordprocessingml.document'}]
    })};
    run('caseForm(caseData)');
    assert.equal(w.document.querySelectorAll('[data-material-row]').length,2);
    assert.equal(find('#c-quiz-items'),null);
    find('#add-material-file').click();
    const row=w.document.querySelectorAll('[data-material-row]')[2];
    const pdf=new w.File(['%PDF-1.4'],'Materyal.pdf',{type:'application/pdf'});
    Object.defineProperty(row.querySelector('input[type=file]'),'files',{value:[pdf]});
    row.querySelector('[data-mat-title]').value='Makale';
    find('#add-material-item').click();
    const link=w.document.querySelectorAll('[data-material-row]')[3];
    link.querySelector('[data-mat-url]').value='https://example.org/indir?id=123';
    link.querySelector('[data-mat-pdf]').checked=true;
    await find('#commit').onclick();
    assert.equal(find('dialog'),null);
    assert.equal(request.headers['X-CSRF-Token'],'test-token');
    assert.equal(request.headers['Content-Type'],undefined);
    const payload=JSON.parse(request.body.get('payload')),items=payload.materials.items;
    assert.equal(request.body.get(items[2].upload).name,pdf.name);
    assert.equal(items[0].url,'https://example.org/ders');
    assert.equal(items[1].file_id,'word-id');
    assert.equal(items[3].pdf,true);
    console.log('PASS admin dialog preserves existing resources, saves file and URL in one request.');
    w.items=[...JSON.parse(w.caseData.materials).items,
        {id:'pdf',file_id:'pdf-id',title:'Materyal',filename:'Materyal.pdf',mime:'application/pdf'},items[3],items[0]];
    run("work={application:{id:'app'},version:{materials:{items}}};trackMaterialClick=(id)=>window.lastClick=id;document.querySelector('#root').innerHTML=renderCaseResources(items);bindCaseResources(items)");
    const tabs=w.document.querySelectorAll('[role=tab]');
    assert.equal(tabs.length,4);
    assert.equal(find('#resource-panel').hidden,true);
    tabs[1].click();
    assert.match(find('#resource-panel iframe').src,/op=resource&app_id=app&file_id=pdf-id$/);
    assert.equal(find('#resource-panel a').href,find('#resource-panel iframe').src);
    tabs[0].click();
    assert.equal(find('#resource-panel iframe'),null);
    assert.equal(find('#resource-panel a').textContent,'Dosyayı indir');
    assert.equal(find('.resource-filename').textContent,'Form.docx');
    tabs[2].click();
    assert.equal(find('#resource-panel iframe').src,items[3].url);
    tabs[2].dispatchEvent(new w.KeyboardEvent('keydown',{key:'ArrowRight'}));
    assert.equal(w.document.activeElement,tabs[3]);
    assert.equal(find('#resource-panel iframe'),null);
    assert.equal(find('#resource-panel a').href,items[0].url);
    assert.equal(w.lastClick,items[0].id);
    console.log('PASS uploaded and linked PDF previews, Word download, link tabs, keyboard navigation and click tracking.');
})().catch(error=>{console.error(error);process.exitCode=1;}).finally(()=>dom.window.close());
