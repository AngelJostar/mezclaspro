const {test}=require('node:test');
const assert=require('node:assert/strict');
const {readFileSync}=require('node:fs');
const {execFileSync}=require('node:child_process');
const path=require('node:path');
const {chromium}=require('playwright');
const {buildSync}=require('esbuild');
const root=path.resolve(__dirname,'../..');
const js=file=>readFileSync(path.join(root,'resources/js',file),'utf8').replace(/^import .*;\s*$/gm,'').replace(/^export /gm,'');
const css=readFileSync(path.join(root,'resources/css/menu-access.css'),'utf8');
const automaticFilters=buildSync({entryPoints:[path.join(root,'resources/js/table-column-filters.js')],bundle:true,write:false,format:'iife'}).outputFiles[0].text;
const manifest=JSON.parse(readFileSync(path.join(root,'public/build/manifest.json'),'utf8'));
const directoryCss=readFileSync(path.join(root,'public/build',manifest['resources/css/app.css'].file),'utf8')+'\n'+readFileSync(path.join(root,'resources/css/users-directory.css'),'utf8');
const fixture=mode=>JSON.parse(execFileSync('php',['tests/Browser/fixtures/menu-access.php',mode],{cwd:root,encoding:'utf8'}));
async function setup(browser,mode,width=1366){
    const data=fixture(mode),writes=[],errors=[];
    const page=await browser.newPage({viewport:{width,height:900}});
    page.on('pageerror',e=>errors.push(e.message));
    await page.route('**/*',async route=>{
        const req=route.request(),url=new URL(req.url());
        if(url.pathname==='/fixture')return route.fulfill({contentType:'text/html',body:`<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="csrf-token" content="test"><meta name="viewport" content="width=device-width,initial-scale=1"><style>${mode==='directory'?directoryCss:''}body{font-family:Arial;margin:24px}*{box-sizing:border-box}</style></head><body>${data.html}<style>${css}</style><script>${js('menu-access.js')}</script>${mode==='wizard'?`<script>${js('personnel-access-wizard.js')}</script>`:''}</body></html>`});
        if(req.method()==='PUT'){
            const payload=req.postDataJSON();writes.push({url:url.pathname,payload});
            if(url.pathname.includes('/positions')){for(const role of payload.roles){const stored=data.data.roles.find(r=>r.id===role.id);stored.access=role.access;stored.version++;}return route.fulfill({json:data.data});}
            const user=data.users[url.pathname.split('/').pop()];user.overrides=payload.access;user.version++;return route.fulfill({json:user});
        }
        if(url.pathname.includes('/permissions/users/'))return route.fulfill({json:data.users[url.pathname.split('/').pop()]});
        if(url.pathname.includes('access-preview'))return route.fulfill({json:data.preview});
        if(url.pathname.includes('programas-disponibles'))return route.fulfill({json:{programs:[]}});
        if(req.method()==='POST'){writes.push({url:url.pathname,body:req.postData()});return mode==='directory'?route.fulfill({json:{message:'Guardado'}}):route.fulfill({contentType:'text/html',body:'Usuario creado'});}
        return route.abort();
    });
    await page.goto('http://localhost/fixture');if(mode==='directory'){await page.locator('main').evaluate(el=>el.classList.add('admin-page'));await page.addScriptTag({content:automaticFilters});}return {page,data,writes,errors};
}
test('tree search, partial selection, accept/cancel, user overrides and reset',async()=>{
    const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
    try{
        const {page,data,writes,errors}=await setup(browser,'matrix');
        const panel=page.locator('[data-permissions-panel]');await panel.waitFor({state:'visible'});
        assert.equal(await page.locator('dialog[open]').count(),0);
        assert.equal(await page.getByRole('tab',{name:'Por puesto'}).getAttribute('aria-selected'),'true');
        const roleId=data.roleId;
        assert.equal(await page.locator(`[data-role="${roleId}"]`).evaluate(el=>el.indeterminate),true);
        await page.locator('[data-permissions-search]').fill('Verificador Distribución');
        assert.equal(await page.locator('[data-permissions-content] .access-role').count(),1);
        if(process.env.ACCESS_SCREENSHOTS)await page.screenshot({path:path.join(process.env.ACCESS_SCREENSHOTS,'permisos-arbol.png')});
        await page.locator(`[data-role="${roleId}"][data-keys="menu.distribucion.deliveries"]`).check();
        await page.locator('[data-save-permissions]').click();
        await page.getByText('Permisos guardados. Los usuarios heredan estos accesos.').waitFor();
        assert.equal(writes.length,1);assert.deepEqual(writes[0].payload.roles[0].access['menu.distribucion.deliveries'],{visible:true,read:true,edit:false});
        await page.locator(`[data-role="${roleId}"][data-keys="menu.distribucion.routes"]`).uncheck();
        await page.locator('[data-cancel-permissions]').click();
        assert.equal(await panel.isVisible(),true);
        await page.locator('[data-permissions-search]').fill('Verificador Distribución');
        assert.equal(await page.locator(`[data-role="${roleId}"][data-keys="menu.distribucion.routes"]`).isChecked(),true);
        await page.locator(`[data-role-users="${roleId}"]`).click();
        await page.locator(`[data-user="${data.userId}"]`).click();
        const userModal=page.locator(`[data-user-editor="${data.userId}"]`);await userModal.waitFor({state:'visible'});
        await userModal.locator('.access-matrix-options summary').click();
        await userModal.locator('[data-matrix-details]').click();
        await userModal.locator('[data-toggle-menu="menu.distribucion"]').click();
        const key='menu.distribucion.routes';
        await userModal.locator(`[data-keys="${key}"][data-flag=edit]`).check();
        assert.equal(await userModal.locator(`[data-keys="${key}"][data-flag=read]`).isChecked(),true);
        assert.equal(await userModal.getByText('Personalizado',{exact:true}).count(),1);
        await userModal.locator('[data-save-user-access]').click();
        await userModal.getByText('Accesos del usuario guardados.',{exact:true}).waitFor();
        assert.equal(writes[1].payload.access[key].edit,true);
        await userModal.locator(`[data-keys="${key}"][data-flag=visible]`).uncheck();
        assert.equal(await userModal.locator(`[data-keys="${key}"][data-flag=edit]`).isChecked(),false);
        assert.equal(await userModal.locator(`[data-keys="${key}"][data-flag=read]`).isChecked(),false);
        await userModal.locator('.access-matrix-options summary').click();
        await userModal.locator('[data-reset-access]').click();
        await userModal.locator('[data-save-user-access]').click();await userModal.getByText('Accesos del usuario guardados.',{exact:true}).waitFor();
        assert.deepEqual(writes[2].payload.access,{});assert.deepEqual(errors,[]);
        if(process.env.ACCESS_SCREENSHOTS)await page.screenshot({path:path.join(process.env.ACCESS_SCREENSHOTS,'permisos-usuarios.png')});
        await page.close();
    }finally{await browser.close();}
});
test('inline permissions and tabs remain usable at mobile width',async()=>{
    const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
    try{const {page,errors}=await setup(browser,'matrix',390);const box=await page.locator('[data-permissions-panel]').boundingBox();assert.ok(box.x>=0&&box.x+box.width<=391);await page.getByRole('tab',{name:'Por usuario'}).click();assert.equal(await page.getByRole('tab',{name:'Por usuario'}).getAttribute('aria-selected'),'true');assert.equal(await page.locator('[data-user]').count()>0,true);await page.getByRole('tab',{name:'Por usuario'}).press('ArrowLeft');assert.equal(await page.getByRole('tab',{name:'Por puesto'}).getAttribute('aria-selected'),'true');assert.equal(await page.locator('dialog[open]').count(),0);assert.deepEqual(errors,[]);}finally{await browser.close();}
});

test('user popup simplifies access levels, cancels drafts and saves only the chosen user',async()=>{
    const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
    try{
        const {page,data,writes,errors}=await setup(browser,'matrix');
        const key='menu.distribucion.routes',delivery='menu.distribucion.deliveries';
        await page.getByRole('tab',{name:'Por usuario'}).click();
        await page.locator(`[data-user-name="${data.userId}"]`).click();
        const modal=page.locator('[data-user-access-modal]');await modal.waitFor({state:'visible'});
        const editor=page.locator(`[data-user-editor="${data.userId}"]`);
        await editor.waitFor({state:'visible'});
        assert.equal(await editor.locator(`[data-keys="${key}"]`).count(),0);
        const parent=editor.locator(`[data-keys="${key}|${delivery}"][data-level]`);
        assert.equal(await parent.count(),3);
        assert.deepEqual(await editor.locator('.access-level-heading>span').allTextContents(),['Sin acceso','Solo lectura','Lectura y edición']);
        assert.equal(await editor.locator('.access-simple-table select').count(),0);
        assert.equal(await parent.evaluateAll(els=>els.filter(el=>el.indeterminate).length),2);
        await editor.locator(`[data-keys="${key}|${delivery}"][data-level=edit]`).check();
        assert.equal(await parent.evaluateAll(els=>els.filter(el=>el.checked).length),1);
        await editor.locator('[data-toggle-menu="menu.distribucion"]').click();
        assert.equal(await editor.locator(`[data-keys="${key}"][data-level=edit]`).isChecked(),true);
        assert.equal(await editor.locator(`[data-keys="${delivery}"][data-level=edit]`).isChecked(),true);
        await editor.locator(`[data-keys="${key}"][data-level=read]`).check();
        await editor.locator(`[data-keys="${delivery}"][data-level=none]`).check();
        assert.equal(await editor.locator('[data-matrix-all]').evaluate(el=>el.indeterminate),true);
        await editor.getByRole('searchbox').fill('Programación de entregas');
        await editor.locator('[data-toggle-menu="menu.distribucion"]').click();
        assert.equal(await editor.locator('tbody tr:not(.access-menu)').count(),0);
        await editor.locator('[data-matrix-all]').check();
        await editor.getByRole('searchbox').fill('');
        assert.equal(await editor.locator(`[data-keys="${key}|${delivery}"][data-level=read]`).isChecked(),true);
        await editor.locator(`[data-keys="${key}"][data-level=edit]`).check();
        assert.equal(await editor.locator(`[data-keys="${key}"][data-level]:checked`).count(),1);
        await editor.locator(`[data-keys="${key}"][data-level=edit]`).click();
        assert.equal(await editor.locator(`[data-keys="${key}"][data-level=edit]`).isChecked(),false);
        assert.equal(await editor.locator(`[data-keys="${delivery}"][data-level=read]`).isChecked(),true);
        await editor.locator(`[data-keys="${key}"][data-level=none]`).focus();
        await page.keyboard.press('Space');
        assert.equal(await editor.locator(`[data-keys="${key}"][data-level=none]`).isChecked(),false);
        assert.equal(await editor.locator(`[data-keys="${key}"][data-level]:checked`).count(),0);
        assert.equal(await editor.locator(`[data-keys="${key}"][data-level=none]`).evaluate(el=>el===document.activeElement),true);
        await editor.locator('[data-cancel-user-access]').click();
        await editor.waitFor({state:'hidden'});
        assert.equal(writes.length,0);
        await page.locator(`[data-user-toggle="${data.userId}"]`).click();
        await modal.locator('[data-user-dialog-content][aria-busy=false]').waitFor();
        assert.equal(await editor.locator(`[data-keys="${key}"][data-level=read]`).isChecked(),true);
        assert.equal(await editor.locator(`[data-keys="${delivery}"][data-level=none]`).isChecked(),true);
        await modal.locator('[data-close-user-access]').click();
        await page.locator(`[data-user-toggle="${data.otherUserId}"]`).click();
        const other=page.locator(`[data-user-editor="${data.otherUserId}"]`);
        await other.waitFor({state:'visible'});
        await other.locator('[data-toggle-menu="menu.distribucion"]').click();
        assert.equal(await other.locator(`[data-keys="${key}"][data-level=read]`).isChecked(),true);
        assert.equal(await other.locator(`[data-keys="${delivery}"][data-level=none]`).isChecked(),true);
        await modal.locator('[data-close-user-access]').click();
        assert.equal(writes.length,0);
        await page.locator(`[data-user="${data.userId}"]`).click();
        await modal.locator('[data-user-dialog-content][aria-busy=false]').waitFor();
        assert.equal(await editor.locator(`[data-keys="${delivery}"][data-level=none]`).isChecked(),true);
        assert.equal(await editor.locator(`[data-keys="${key}"][data-level=read]`).isChecked(),true);
        await editor.locator(`[data-keys="${key}"][data-level=edit]`).check();
        await editor.locator('[data-save-user-access]').click();
        await editor.getByText('Accesos del usuario guardados.',{exact:true}).waitFor();
        assert.equal(writes.length,1);
        assert.ok(writes[0].url.endsWith('/'+data.userId));
        assert.deepEqual(writes[0].payload.access,{[key]:{visible:true,read:true,edit:true}});
        assert.equal(Object.keys(data.users[data.otherUserId].overrides).length,0);
        assert.equal(data.data.roles.find(r=>r.id===data.roleId).access[key].edit,false);
        const closeBox=await modal.locator('[data-close-user-access]').boundingBox(),saveBox=await editor.locator('[data-save-user-access]').boundingBox(),modalBox=await modal.boundingBox();
        assert.ok(closeBox.x>modalBox.x+modalBox.width/2&&closeBox.y<modalBox.y+70);
        assert.ok(saveBox.x>modalBox.x+modalBox.width/2&&saveBox.y+saveBox.height<=900);
        if(process.env.ACCESS_SCREENSHOTS){
            await editor.getByRole('searchbox').fill('Distribución');
            await page.screenshot({path:path.join(process.env.ACCESS_SCREENSHOTS,'permisos-popup-filtrado.png')});
            await editor.getByRole('searchbox').fill('');
            await page.screenshot({path:path.join(process.env.ACCESS_SCREENSHOTS,'permisos-popup.png')});
        }
        await editor.locator(`[data-keys="${key}"][data-level=none]`).check();
        await page.keyboard.press('Escape');await modal.waitFor({state:'hidden'});
        await page.locator(`[data-user-name="${data.userId}"]`).click();
        await modal.locator('[data-user-dialog-content][aria-busy=false]').waitFor();
        assert.equal(await editor.locator(`[data-keys="${key}"][data-level=edit]`).isChecked(),true);
        assert.equal(writes.length,1);
        assert.deepEqual(errors,[]);
    }finally{await browser.close();}
});

test('column select-all applies each level to collapsed submenus and respects search before saving',async()=>{
    const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
    try{
        const {page,data,writes,errors}=await setup(browser,'matrix');
        await page.getByRole('tab',{name:'Por usuario'}).click();
        await page.locator(`[data-user-name="${data.userId}"]`).click();
        const editor=page.locator(`[data-user-editor="${data.userId}"]`);
        await editor.waitFor({state:'visible'});
        assert.equal(await editor.locator('[data-toggle-menu][aria-expanded=true]').count(),0);
        for(const level of ['edit','read','none','read']){
            await editor.locator(`[data-level-all="${level}"]`).click();
            assert.equal(await editor.locator('[data-level]').evaluateAll((els,selected)=>els.every(el=>el.checked===(el.dataset.level===selected)&&!el.indeterminate),level),true);
            assert.equal(await editor.locator(`[data-level-all="${level}"]`).evaluate(el=>el===document.activeElement),true);
        }
        for(const level of ['read','edit']){
            const checkbox=editor.locator(`input[data-level-all="${level}"]`);
            await checkbox.check();
            assert.equal(await checkbox.isChecked(),true);
            await checkbox.uncheck();
            assert.equal(await checkbox.isChecked(),false);
            assert.equal(await checkbox.evaluate(el=>el.indeterminate),false);
            assert.equal(await editor.locator(`[data-level="${level}"]:checked`).count(),0);
            assert.equal(await editor.locator('[data-level]').evaluateAll(els=>els.every(el=>el.checked===(el.dataset.level==='none'))),true);
        }
        await editor.locator('[data-level-all=none]').uncheck();
        assert.equal(await editor.locator('[data-level]:checked').count(),0);
        assert.equal(await editor.locator('[data-level-all=none]').isChecked(),false);
        await editor.locator('[data-level-all=none]').check();
        assert.equal(await editor.locator('[data-level]').evaluateAll(els=>els.every(el=>el.checked===(el.dataset.level==='none'))),true);
        await editor.locator('[data-level-all=none]').uncheck();
        await editor.locator('.access-column-all').filter({has:page.locator('[data-level-all=read]')}).click();
        assert.equal(await editor.locator('[data-level-all=read]').isChecked(),true);
        assert.equal(writes.length,0);
        await editor.getByRole('searchbox').fill('Programación de entregas');
        await editor.locator('[data-toggle-menu="menu.distribucion"]').click();
        await editor.locator('[data-level-all=edit]').press('Space');
        assert.equal(await editor.locator('[data-level-all=edit]').isChecked(),true);
        await editor.locator('[data-level-all=edit]').press('Space');
        assert.equal(await editor.locator('[data-level-all=edit]').isChecked(),false);
        await editor.getByRole('searchbox').fill('');
        assert.equal(await editor.locator('[data-level-all=read]').evaluate(el=>el.indeterminate),true);
        assert.equal(await editor.locator(`[data-keys="menu.distribucion.routes|menu.distribucion.deliveries"][data-level=read]`).evaluate(el=>el.indeterminate),true);
        await editor.getByRole('searchbox').fill('Programación de entregas');
        await editor.locator('[data-level-all=edit]').check();
        await editor.getByRole('searchbox').fill('sin resultados xyz');
        assert.equal(await editor.locator('[data-level-all]:disabled').count(),3);
        await editor.getByRole('searchbox').fill('');
        await editor.locator('[data-save-user-access]').click();
        await editor.getByText('Accesos del usuario guardados.',{exact:true}).waitFor();
        assert.equal(writes.length,1);
        assert.ok(writes[0].url.endsWith('/'+data.userId));
        const saved={...data.users[data.userId].inherited,...writes[0].payload.access};
        const keys=data.data.tree.flatMap(menu=>menu.children||[menu]).map(leaf=>leaf.permission);
        keys.forEach(key=>assert.deepEqual(saved[key],{visible:true,read:true,edit:key==='menu.distribucion.deliveries'}));
        assert.equal(Object.keys(data.users[data.otherUserId].overrides).length,0);
        if(process.env.ACCESS_SCREENSHOTS)await page.screenshot({path:path.join(process.env.ACCESS_SCREENSHOTS,'permisos-seleccionar-todos.png')});
        assert.deepEqual(errors,[]);
    }finally{await browser.close();}
});

test('individual and parent permissions can be deselected and no-access deselection never grants access',async()=>{
    const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
    try{
        const {page,data,writes,errors}=await setup(browser,'matrix');
        await page.getByRole('tab',{name:'Por usuario'}).click();
        await page.locator(`[data-user-name="${data.userId}"]`).click();
        const editor=page.locator(`[data-user-editor="${data.userId}"]`);
        await editor.waitFor({state:'visible'});
        const key='menu.distribucion.routes',delivery='menu.distribucion.deliveries',group=`${key}|${delivery}`;
        await editor.locator('[data-toggle-menu="menu.distribucion"]').click();
        for(const level of ['read','edit']){
            const all=editor.locator(`[data-level-all="${level}"]`);
            await all.check();
            await editor.locator(`[data-keys="${key}"][data-level="${level}"]`).uncheck();
            assert.equal(await editor.locator(`[data-keys="${key}"][data-level="${level}"]`).isChecked(),false);
            assert.equal(await editor.locator(`[data-keys="${delivery}"][data-level="${level}"]`).isChecked(),true);
            assert.equal(await all.evaluate(el=>el.indeterminate),true);
            await all.click();
            assert.equal(await all.isChecked(),true);
            await editor.locator(`[data-keys="${group}"][data-level="${level}"]`).uncheck();
            assert.equal(await editor.locator(`[data-keys="${key}"][data-level="${level}"]`).isChecked(),false);
            assert.equal(await editor.locator(`[data-keys="${delivery}"][data-level="${level}"]`).isChecked(),false);
            assert.ok(await editor.locator(`[data-level="${level}"]:checked`).count()>0);
            await all.click();
            assert.equal(await all.isChecked(),true);
            await all.click();
            assert.equal(await editor.locator(`[data-level="${level}"]:checked`).count(),0);
        }
        await editor.locator(`[data-keys="${key}"][data-level=none]`).uncheck();
        assert.equal(await editor.locator(`[data-keys="${key}"][data-level]:checked`).count(),0);
        assert.equal(await editor.locator(`[data-keys="${delivery}"][data-level=none]`).isChecked(),true);
        assert.equal(await editor.locator('[data-level-all=none]').evaluate(el=>el.indeterminate),true);
        await editor.locator('[data-level-all=none]').click();
        assert.equal(await editor.locator('[data-level-all=none]').isChecked(),true);
        await editor.locator('[data-level-all=none]').click();
        assert.equal(await editor.locator('[data-level]:checked').count(),0);
        await editor.locator('[data-save-user-access]').click();
        await editor.getByText('Accesos del usuario guardados.',{exact:true}).waitFor();
        assert.equal(await editor.locator('[data-level]:checked').count(),0);
        const saved={...data.users[data.userId].inherited,...writes[0].payload.access};
        data.data.tree.flatMap(menu=>menu.children||[menu]).forEach(leaf=>assert.deepEqual(saved[leaf.permission],{visible:false,read:false,edit:false}));
        assert.equal(Object.keys(data.users[data.otherUserId].overrides).length,0);
        assert.deepEqual(errors,[]);
    }finally{await browser.close();}
});

test('conflicting user save retains its draft and can reload current permissions before retrying',async()=>{
    const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
    try{
        const {page,data,writes,errors}=await setup(browser,'matrix');
        const key='menu.distribucion.routes';let reject=true;
        await page.route(`**/permissions/users/${data.userId}`,route=>{
            if(route.request().method()==='PUT'&&reject)return route.fulfill({status:409,json:{message:'Los permisos del puesto cambiaron. Vuelve a abrir la matriz.'}});
            return route.fallback();
        });
        await page.getByRole('tab',{name:'Por usuario'}).click();
        await page.locator(`[data-user="${data.userId}"]`).click();
        const editor=page.locator(`[data-user-editor="${data.userId}"]`);
        await editor.waitFor({state:'visible'});
        await editor.getByRole('searchbox').fill('Distribución');
        await editor.locator(`[data-keys="${key}"][data-level=edit]`).check();
        await editor.locator('[data-save-user-access]').click();
        await editor.locator('.access-error').waitFor({state:'visible'});
        assert.equal(await editor.locator(`[data-keys="${key}"][data-level=edit]`).isChecked(),true);
        assert.equal(writes.length,0);
        data.users[data.userId].version=5;data.users[data.userId].revision='new-revision';
        await editor.locator('[data-reload-user-access]').click();
        await page.locator('[data-user-dialog-content][aria-busy=false]').waitFor({state:'visible'});
        assert.equal(await editor.locator(`[data-keys="${key}"][data-level=read]`).isChecked(),true);
        reject=false;
        await editor.locator(`[data-keys="${key}"][data-level=edit]`).check();
        await editor.locator('[data-save-user-access]').click();
        await editor.getByText('Accesos del usuario guardados.',{exact:true}).waitFor();
        assert.equal(writes[0].payload.version,5);assert.equal(writes[0].payload.revision,'new-revision');
        assert.deepEqual(errors,[]);
    }finally{await browser.close();}
});

test('read-only viewers can expand the user tree but cannot change or save permissions',async()=>{
    const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
    try{
        const {page,data,writes,errors}=await setup(browser,'readonly',390);
        await page.getByRole('tab',{name:'Por usuario'}).click();
        await page.locator(`[data-user-toggle="${data.userId}"]`).click();
        const editor=page.locator(`[data-user-editor="${data.userId}"]`);
        await editor.waitFor({state:'visible'});
        await editor.locator('.access-matrix-options summary').click();
        await editor.locator('[data-matrix-expand]').click();
        assert.equal(await editor.locator('input[type=checkbox]:enabled').count(),0);
        assert.equal(await editor.locator('select:enabled').count(),0);
        assert.equal(await editor.locator('[data-save-user-access]').isDisabled(),true);
        assert.equal(await editor.locator('[data-reset-access]').isDisabled(),true);
        assert.equal(await editor.locator('[data-level-all]').count(),3);
        assert.equal(await editor.locator('[data-level-all]:enabled').count(),0);
        await editor.locator('.access-matrix-options summary').click();
        await editor.locator('[data-matrix-collapse]').click();
        assert.equal(await editor.locator('[data-toggle-menu][aria-expanded=true]').count(),0);
        const box=await page.locator('[data-permissions-panel]').boundingBox();assert.ok(box.x+box.width<=391);
        const treeBox=await editor.locator('.access-simple-table').boundingBox();assert.ok(treeBox.x+treeBox.width<=391);
        const modalBox=await page.locator('[data-user-access-modal]').boundingBox();assert.ok(modalBox.x>=0&&modalBox.x+modalBox.width<=391&&modalBox.y+modalBox.height<=901);
        if(process.env.ACCESS_SCREENSHOTS)await page.screenshot({path:path.join(process.env.ACCESS_SCREENSHOTS,'permisos-popup-movil.png')});
        assert.equal(writes.length,0);assert.deepEqual(errors,[]);
    }finally{await browser.close();}
});
test('new user wizard inherits accesses, reviews final menu and submits personal edit rights',async()=>{
    const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
    try{
        const {page,writes,errors}=await setup(browser,'wizard');await page.locator('[data-open-personnel-create]').click();
        const modal=page.locator('[data-personnel-create-modal]');await modal.waitFor({state:'visible'});
        await modal.locator('[name=first_name]').fill('Ana');await modal.locator('[name=paternal_surname]').fill('Prueba');await modal.locator('[name=personal_email]').fill('ana@example.test');
        await modal.locator('[name=laboratory_id]').selectOption('1');await modal.locator('[name=department]').selectOption('Calidad');await modal.locator('[name=hire_date]').fill('2026-01-01');
        await modal.locator('[name="positions[]"][value="Verificador"]').check();await modal.locator('[name=username]').fill('ana.prueba');await modal.locator('[name=password]').fill('test-password');
        await modal.locator('[data-wizard-next]').click();await modal.locator('[data-wizard-matrix]').waitFor({state:'visible'});
        assert.equal(await modal.locator('[data-keys="menu.distribucion.routes"][data-flag=read]').isChecked(),true);
        await modal.locator('[data-keys="menu.distribucion.routes"][data-flag=edit]').check();await modal.locator('[data-wizard-next]').click();
        await modal.getByText('Vista previa del menú',{exact:true}).waitFor();assert.match(await modal.locator('.access-preview').innerText(),/Catálogo de rutas/);
        if(process.env.ACCESS_SCREENSHOTS)await page.screenshot({path:path.join(process.env.ACCESS_SCREENSHOTS,'nuevo-usuario-revision.png')});
        await modal.locator('[data-save-personnel]').click();await page.getByText('Usuario creado',{exact:true}).waitFor();
        assert.equal(writes.length,1);assert.match(writes[0].body,/access_reviewed/);assert.match(writes[0].body,/menu.distribucion.routes/);assert.deepEqual(errors,[]);
    }finally{await browser.close();}
});

test('user directory shows both logins and submits edits to the shared credential endpoints',async()=>{
    const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
    try{
        const {page,data,writes,errors}=await setup(browser,'directory');
        const row=page.locator(`[data-account-id="${data.userId}"]`);
        assert.equal(await row.locator('[data-credential-cell]').count(),4);
        assert.match(await row.innerText(),/usuario.demo/);assert.match(await row.innerText(),/training-demo/);
        const field=row.locator('[data-field="password"]');
        await field.locator('[data-inline-start]').click();await field.locator('input[name="password"]').fill('clave-prueba-nueva');
        await field.locator('[data-inline-cancel]').click();assert.equal(writes.length,0);
        await field.locator('[data-inline-start]').click();await field.locator('input[name="password"]').fill('clave-prueba-nueva');
        await field.locator('[data-inline-submit]').click();
        await field.locator('[data-inline-value]').filter({hasText:'clave-prueba-nueva'}).waitFor();
        assert.equal(writes.length,1);assert.match(writes[0].url,/\/users\/\d+\/password$/);
        assert.match(writes[0].body,/name="password"\r?\n\r?\nclave-prueba-nueva/);
        assert.match(await row.locator('[data-credential-cell="training_password"]').innerText(),/training-demo/);
        if(process.env.ACCESS_SCREENSHOTS)await page.screenshot({path:path.join(process.env.ACCESS_SCREENSHOTS,'usuarios-accesos.png')});
        assert.deepEqual(errors,[]);
    }finally{await browser.close();}
});

test('all directory headers filter the correct columns, including grouped headers and saved credentials',async()=>{
    const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
    try{
        const {page,data,writes,errors}=await setup(browser,'directory');
        const table=page.locator('[data-users-directory] table'),panel=page.locator('[id^="automatic-table-filter-"][id$="-panel"]:visible');
        assert.equal(await table.locator('thead th').count(),10);
        assert.equal(await table.locator('thead th button[data-table-column-trigger]').count(),10);
        await table.getByRole('button',{name:'Filtrar Acceso al software',exact:true}).click();
        assert.match(await panel.locator('[data-filter-options]').innerText(),/usuario.demo · test-password/);
        await panel.locator('[data-filter-cancel]').click();
        await table.getByRole('button',{name:'Filtrar Acceso a capacitación',exact:true}).click();
        assert.match(await panel.locator('[data-filter-options]').innerText(),/cap.usuario.demo · training-demo/);
        await panel.locator('[data-filter-cancel]').click();
        const row=table.locator(`[data-account-id="${data.userId}"]`),field=row.locator('[data-field="username"]');
        await field.locator('[data-inline-start]').click();await field.locator('input[name=username]').fill('cambio-sin-guardar');
        await table.getByRole('button',{name:'Filtrar Usuario software',exact:true}).click();
        assert.match(await panel.locator('[data-filter-options]').innerText(),/usuario.demo/);
        assert.doesNotMatch(await panel.locator('[data-filter-options]').innerText(),/cambio-sin-guardar|Guardar|Cancelar/);
        await panel.locator('[data-filter-all]').uncheck();
        await panel.locator('[data-filter-options] label').filter({hasText:'usuario.demo'}).getByRole('checkbox').check();
        await panel.locator('[data-filter-accept]').click();
        assert.equal(await table.locator('tbody tr:visible').count(),1);
        assert.equal(await row.isVisible(),true);
        assert.match(await page.locator('#users-column-filter-summary').innerText(),/^1 de /);
        await field.locator('[data-inline-cancel]').click();
        await table.getByRole('button',{name:'Filtrar Usuario software',exact:true}).click();
        await panel.locator('[data-filter-all]').check();await panel.locator('[data-filter-accept]').click();
        assert.ok(await table.locator('tbody tr:visible').count()>1);
        await table.getByRole('button',{name:'Filtrar Contraseña capacitación',exact:true}).click();
        await panel.locator('[data-filter-all]').uncheck();
        await panel.locator('[data-filter-options] label').filter({hasText:'training-demo'}).getByRole('checkbox').check();
        await panel.locator('[data-filter-accept]').click();
        assert.equal(await table.locator('tbody tr:visible').count(),1);assert.equal(await row.isVisible(),true);
        await table.getByRole('button',{name:'Filtrar Contraseña capacitación',exact:true}).click();
        await panel.locator('[data-filter-all]').check();await panel.locator('[data-filter-accept]').click();
        await table.getByRole('button',{name:'Filtrar Acciones',exact:true}).click();
        assert.match(await panel.locator('[data-filter-options]').innerText(),/Acceso completo|Ver permisos/);
        await panel.locator('[data-filter-cancel]').click();
        if(process.env.ACCESS_SCREENSHOTS)await page.screenshot({path:path.join(process.env.ACCESS_SCREENSHOTS,'usuarios-filtros.png')});
        assert.equal(writes.length,0);assert.deepEqual(errors,[]);
    }finally{await browser.close();}
});
