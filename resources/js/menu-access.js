import '../css/menu-access.css';
export const escape = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const clone = value => JSON.parse(JSON.stringify(value));
const fold = value => String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
const none = () => ({visible:false,read:false,edit:false});
const leaves = menu => menu.children || [menu];
const accessLevels = {none:'Sin acceso',read:'Solo lectura',edit:'Lectura y edición'};
export async function accessRequest(url, method = 'GET', data) {
    const response = await fetch(url, {method, cache:'no-store', credentials:'same-origin', headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]')?.content || document.querySelector('input[name=_token]')?.value || ''}, body:data ? JSON.stringify(data) : undefined});
    const result = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'No fue posible guardar los permisos. Intenta nuevamente.');
    return result;
}
export class UserAccessMatrix {
    constructor(root, tree, inherited, overrides = {}, editable = true, options = {}) {
        this.root=root; this.tree=tree; this.inherited=inherited; this.overrides={...clone(overrides)}; this.editable=editable; this.search=''; this.expanded=new Set(options.collapsed ? [] : tree.map(m=>m.permission)); this.searchCollapsed=new Set(); this.onChange=options.onChange;
        this.simple=!!options.simple;this.detailed=false;root.classList.toggle('access-matrix-simple',this.simple);
        this.cleared=new Set(options.cleared||[]);
        root.innerHTML=this.simple
            ? `<div class="access-toolbar"><input type="search" aria-label="Buscar menú o submenú" placeholder="Buscar menú"><details class="access-matrix-options"><summary>Opciones</summary><div><button type="button" data-matrix-expand>Expandir todo</button><button type="button" data-matrix-collapse>Contraer todo</button><button type="button" data-matrix-details>Ver controles detallados</button><button type="button" data-reset-access>Restablecer permisos del puesto</button><p>Sin acceso oculta el submenú. Edición incluye lectura.</p></div></details></div><div class="access-matrix-selection"><label title="Selecciona los resultados de la búsqueda en solo lectura, incluidos los submenús contraídos."><input type="checkbox" data-matrix-all> Seleccionar todo</label><span data-selection-count></span></div><div class="access-scroll" data-matrix-table></div>`
            : `<div class="access-toolbar"><input type="search" aria-label="Buscar menú o submenú" placeholder="Buscar menú o submenú"><button type="button" data-matrix-expand>＋ Expandir todo</button><button type="button" data-matrix-collapse>− Contraer todo</button><button type="button" data-reset-access>Restablecer permisos del puesto</button></div><div class="access-matrix-selection"><label><input type="checkbox" data-matrix-all> Seleccionar todo</label><span>Habilita Visible y Lectura en los resultados, incluidos los submenús contraídos.</span></div><p class="access-muted">Edición incluye Lectura. Ocultar un submenú retira su acceso.</p><div class="access-scroll" data-matrix-table></div>`;
        root.querySelector('input[type=search]').addEventListener('input',e=>{this.search=fold(e.target.value);this.searchCollapsed.clear();this.render();});
        root.querySelector('[data-matrix-expand]').addEventListener('click',()=>{this.expanded=new Set(tree.map(m=>m.permission));this.searchCollapsed.clear();this.render();});
        root.querySelector('[data-matrix-collapse]').addEventListener('click',()=>{this.expanded.clear();this.search='';root.querySelector('input[type=search]').value='';this.render();});
        root.querySelector('[data-matrix-all]').addEventListener('change',e=>{if(editable)this.change(this.matchingKeys(),'visible',e.target.checked);});
        root.querySelector('[data-reset-access]').disabled=!editable;
        root.querySelector('[data-reset-access]').addEventListener('click',()=>{this.overrides={};this.cleared.clear();this.render();});
        if(this.simple)root.querySelector('[data-matrix-table]').insertAdjacentHTML('beforebegin','<p class="access-muted">Sin casillas marcadas, el submenú permanece sin acceso.</p>');
        root.querySelector('[data-matrix-details]')?.addEventListener('click',e=>{this.detailed=!this.detailed;e.target.textContent=this.detailed?'Volver a vista sencilla':'Ver controles detallados';this.render();});
        const optionsMenu=root.querySelector('.access-matrix-options');
        optionsMenu?.addEventListener('click',e=>{if(e.target.closest('button')){optionsMenu.open=false;optionsMenu.querySelector('summary').focus();}});
        optionsMenu?.addEventListener('keydown',e=>{if(e.key==='Escape'){optionsMenu.open=false;optionsMenu.querySelector('summary').focus();}});
        root.querySelector('[data-matrix-table]').addEventListener('click',e=>{const b=e.target.closest('[data-toggle-menu]');if(b){const k=b.dataset.toggleMenu,set=this.search?this.searchCollapsed:this.expanded;set.has(k)?set.delete(k):set.add(k);this.render();}const r=e.target.closest('[data-reset-row]');if(r){delete this.overrides[r.dataset.resetRow];this.cleared.delete(r.dataset.resetRow);this.render();}});
        root.querySelector('[data-matrix-table]').addEventListener('change',e=>{
            const el=e.target;if(!editable)return;
            if(el.hasAttribute('data-level-all')){this.toggleLevel(this.matchingKeys(),el.dataset.levelAll,el.checked);return;}
            if(el.hasAttribute('data-level')){this.toggleLevel(el.dataset.keys.split('|'),el.value,el.checked);return;}
            if(!el.dataset.flag)return;
            this.change(el.dataset.keys.split('|'),el.dataset.flag,el.checked);
        });this.render();
    }
    effective(){return {...this.inherited,...this.overrides};}
    matchingKeys(){return this.tree.flatMap(menu=>leaves(menu).filter(l=>fold(menu.label+' '+l.label).includes(this.search)).map(l=>l.permission));}
    change(keys,flag,checked){
        keys.forEach(key=>{let state={...none(),...this.effective()[key]};state[flag]=checked;
            if(flag==='visible'&&!checked)state=none();
            if(flag==='visible'&&checked)state.read=true;
            if(flag==='edit'&&checked){state.visible=true;state.read=true;}
            if(flag==='read'&&checked)state.visible=true;
            if(flag==='read'&&!checked)state.edit=false;
            this.storeState(key,state);
        });this.render();
    }
    storeState(key,state){
        this.cleared.delete(key);
        if(['visible','read','edit'].every(f=>state[f]===(this.inherited[key]||none())[f]))delete this.overrides[key];else this.overrides[key]=state;
    }
    toggleLevel(keys,level,checked){
        if(checked){this.setLevel(keys,level);return;}
        const values=this.effective();
        this.setLevel(keys.filter(key=>this.selectedLevel(key,values)===level),level==='none'?'':'none');
    }
    setLevel(keys,level){
        if(!['','none','read','edit'].includes(level))return;
        keys.forEach(key=>{this.storeState(key,{visible:level==='read'||level==='edit',read:level==='read'||level==='edit',edit:level==='edit'});if(level==='')this.cleared.add(key);});this.render();
    }
    level(value){return !value?.visible?'none':value.edit?'edit':value.read?'read':'visible';}
    // Clearing the no-access checkbox never grants permissions; only its visual selection is cleared.
    selectedLevel(key,values){const level=this.level(values[key]);return level==='none'&&this.cleared.has(key)?'':level;}
    simpleControl(keys,label,values,states){
        return Object.entries(accessLevels).map(([level,text])=>{
            const count=keys.filter(k=>this.selectedLevel(k,values)===level).length,index=states.push(count>0&&count<keys.length)-1;
            return `<td class="access-level-cell"><label title="${escape(text)}: ${count} de ${keys.length} submenús"><input type="checkbox" data-level="${level}" value="${level}" data-state="${index}" data-keys="${escape(keys.join('|'))}" aria-label="${escape(text)}: ${escape(label)}" ${count===keys.length?'checked':''} ${!this.editable?'disabled':''}></label></td>`;
        }).join('');
    }
    render(){
        const focused=this.root.contains(document.activeElement)?document.activeElement:null;
        const focusKey=focused?.dataset.keys,focusFlag=focused?.dataset.flag,focusLevel=focused?.dataset.level,focusBulk=focused?.dataset.levelAll,focusMenu=focused?.dataset.toggleMenu,focusIsParent=focused?.closest('tr')?.classList.contains('access-menu');
        const simple=this.simple&&!this.detailed;
        const values=this.effective(), states=[],keys=this.matchingKeys();
        const checks=keys=>['visible','read','edit'].map(flag=>{const count=keys.filter(k=>values[k]?.[flag]).length;const index=states.push(count>0&&count<keys.length)-1;return `<td class="access-center"><input type="checkbox" data-state="${index}" data-keys="${escape(keys.join('|'))}" data-flag="${flag}" aria-label="${{visible:'Visible',read:'Lectura',edit:'Edición'}[flag]}: ${escape(keys.map(k=>this.tree.flatMap(leaves).find(l=>l.permission===k)?.label).join(', '))}" ${count===keys.length?'checked':''} ${!this.editable?'disabled':''}></td>`;}).join('');
        let rows='';
        this.tree.forEach(menu=>{const items=leaves(menu).filter(l=>fold(menu.label+' '+l.label).includes(this.search));if(!items.length)return;
            const open=this.search?!this.searchCollapsed.has(menu.permission):this.expanded.has(menu.permission);
            if(menu.children)rows+=`<tr class="access-menu"><td><div class="access-node"><button type="button" class="access-expander" data-toggle-menu="${menu.permission}" aria-expanded="${!!open}" aria-label="${open?'Contraer':'Desplegar'} ${escape(menu.label)}">${open?'−':'+'}</button><strong>${escape(menu.label)}</strong></div></td>${simple?this.simpleControl(items.map(l=>l.permission),menu.label,values,states):checks(items.map(l=>l.permission))+'<td></td><td></td>'}</tr>`;
            if(!menu.children||open)items.forEach(leaf=>{
                const personal=Object.hasOwn(this.overrides,leaf.permission);
                const reset=personal&&this.editable?`<button type="button" data-reset-row="${leaf.permission}" aria-label="Restablecer ${escape(leaf.label)}" title="Usar los permisos del puesto">${simple?'↶':'Restablecer'}</button>`:'';
                rows+=`<tr><td class="${menu.children?'access-leaf-cell':''}" style="padding-left:${menu.children?44:14}px"><span title="${personal?'Permiso personalizado':'Heredado del puesto'}">${escape(leaf.label)}</span>${simple&&personal?`<span class="access-personal-note">Personalizado ${reset}</span>`:''}${simple&&this.level(values[leaf.permission])==='visible'?'<span class="access-personal-note">Visible sin lectura · Ver controles detallados</span>':''}</td>${simple?this.simpleControl([leaf.permission],leaf.label,values,states):checks([leaf.permission])+`<td><span class="access-origin ${personal?'personal':''}">${personal?'Personalizado':'Heredado'}</span></td><td>${reset}</td>`}</tr>`;
            });
        });
        const levelHeaders=simple?Object.entries(accessLevels).map(([level,label])=>{
            const disabled=!this.editable||!keys.length?'disabled':'',title=`Aplicar ${label.toLowerCase()} a todos los resultados, incluidos los submenús contraídos.`;
            const count=keys.filter(key=>this.selectedLevel(key,values)===level).length,index=states.push(count>0&&count<keys.length)-1;
            const control=`<label class="access-column-all" title="${title} Desmarca para quitar la selección."><input type="checkbox" data-level-all="${level}" data-state="${index}" aria-label="Seleccionar todos: ${label}" ${count>0&&count===keys.length?'checked':''} ${disabled}><span>Seleccionar todos</span></label>`;
            return `<th class="access-level-heading" scope="col"><span>${label}</span>${control}</th>`;
        }).join(''):'';
        this.root.querySelector('[data-matrix-table]').innerHTML=`<table class="access-tree ${simple?'access-simple-table':''}" data-disable-column-filters><thead><tr><th>Menú / Submenú</th>${simple?levelHeaders:'<th>Visible</th><th>Lectura</th><th>Edición</th><th>Origen</th><th></th>'}</tr></thead><tbody>${rows||`<tr><td colspan="${simple?4:6}" class="access-empty">No hay resultados.</td></tr>`}</tbody></table>`;
        this.root.querySelectorAll('[data-state]').forEach(el=>{el.indeterminate=states[el.dataset.state];});
        const count=keys.filter(k=>values[k]?.visible&&values[k]?.read).length,all=this.root.querySelector('[data-matrix-all]');
        all.checked=count>0&&count===keys.length;all.indeterminate=count>0&&count<keys.length;all.disabled=!this.editable||!keys.length;
        const counter=this.root.querySelector('[data-selection-count]');if(counter)counter.textContent=`${count} de ${keys.length} accesos`;
        if(focusKey&&focusLevel)Array.from(this.root.querySelectorAll('[data-level]')).find(el=>el.dataset.keys===focusKey&&el.dataset.level===focusLevel&&el.closest('tr').classList.contains('access-menu')===focusIsParent)?.focus({preventScroll:true});
        if(focusKey&&focusFlag)Array.from(this.root.querySelectorAll('[data-flag]')).find(el=>el.dataset.keys===focusKey&&el.dataset.flag===focusFlag&&el.closest('tr').classList.contains('access-menu')===focusIsParent)?.focus({preventScroll:true});
        if(focusMenu)Array.from(this.root.querySelectorAll('[data-toggle-menu]')).find(el=>el.dataset.toggleMenu===focusMenu)?.focus({preventScroll:true});
        if(focusBulk)this.root.querySelector(`[data-level-all="${focusBulk}"]`)?.focus({preventScroll:true});
        this.onChange?.();
    }
    review(){
        const values=this.effective();let rows='',preview='';
        this.tree.forEach(menu=>{let visible=[];leaves(menu).forEach(l=>{const s=values[l.permission]||none();if(s.visible)visible.push(l);rows+=`<tr><td>${escape(menu.children?menu.label+' / '+l.label:l.label)}</td><td>${s.visible?'Sí':'No'}</td><td>${s.read?'Sí':'No'}</td><td>${s.edit?'Sí':'No'}</td><td>${Object.hasOwn(this.overrides,l.permission)?'Personalizado':'Heredado'}</td></tr>`;});if(visible.length)preview+=`<li><strong>${escape(menu.label)}</strong>${menu.children?'<ul>'+visible.map(l=>`<li>${escape(l.label)}</li>`).join('')+'</ul>':''}</li>`;});
        return `<div class="access-review"><div class="access-scroll"><table class="access-tree" data-disable-column-filters><thead><tr><th>Permisos finales</th><th>Visible</th><th>Lectura</th><th>Edición</th><th>Origen</th></tr></thead><tbody>${rows}</tbody></table></div><aside class="access-preview"><h3>Vista previa del menú</h3>${preview?'<ul>'+preview+'</ul>':'Sin menús habilitados.'}</aside></div>`;
    }
}

// Keep a separate draft and editor for every user while navigating the tree.
class UserPermissionTree {
    constructor(getData, onChange) {
        this.getData=getData; this.onChange=onChange; this.states=new Map();
        this.root=document.createElement('div'); this.root.className='access-user-tree';
        this.current=null;
        this.dialog=document.createElement('dialog');this.dialog.className='access-ui access-dialog access-user-dialog';this.dialog.id='user-access-dialog';this.dialog.dataset.userAccessModal='';this.dialog.setAttribute('aria-labelledby','user-access-dialog-title');
        this.dialog.innerHTML='<header><div><h2 id="user-access-dialog-title" data-user-dialog-title>Accesos del usuario</h2><p data-user-dialog-description></p></div><button type="button" data-close-user-access aria-label="Cerrar accesos del usuario">×</button></header><div class="access-user-dialog-content" data-user-dialog-content></div>';
        document.body.append(this.dialog);
        this.dialog.querySelector('[data-close-user-access]').addEventListener('click',()=>this.close());
        this.dialog.addEventListener('cancel',e=>{e.preventDefault();this.close();});
        this.root.addEventListener('click',e=>{
            const toggle=e.target.closest('[data-user-toggle],[data-user],[data-user-name]');
            if(toggle)this.toggle(Number(toggle.dataset.userToggle||toggle.dataset.user||toggle.dataset.userName));
        });
    }
    state(id){
        if(!this.states.has(id))this.states.set(id,{id,open:false,loading:false,saving:false,payload:null,matrix:null,editor:null,message:'',error:false});
        return this.states.get(id);
    }
    dirty(state){
        if(!state.matrix||!state.payload)return false;
        const current=state.matrix.overrides,saved=state.payload.overrides;
        return [...new Set([...Object.keys(current),...Object.keys(saved)])].some(key=>
            !current[key]||!saved[key]||['visible','read','edit'].some(flag=>current[key][flag]!==saved[key][flag]));
    }
    pending(){return [...this.states.values()].filter(s=>this.dirty(s)).length;}
    show(container, search, role){
        this.search=search;this.role=role;
        container.replaceChildren(this.root);this.render();
    }
    render(){
        const data=this.getData(),users=data.users.filter(u=>(!this.role||u.roles.includes(this.role))&&fold(u.name+' '+u.username+' '+data.roles.filter(r=>u.roles.includes(r.id)).map(r=>r.name).join(' ')).includes(this.search));
        this.root.innerHTML=`${this.role?'<div class="access-user-filter"><button type="button" data-all-users>Mostrar todos los usuarios</button></div>':''}<table class="access-tree access-user-list" data-disable-column-filters><thead><tr><th>Usuario</th><th>Puestos</th><th>Accesos</th></tr></thead><tbody>${users.map(u=>{
            const s=this.state(u.id);
            return `<tr class="access-user-row" data-user-row="${u.id}"><td><div class="access-node"><button type="button" class="access-expander" data-user-toggle="${u.id}" aria-haspopup="dialog" aria-controls="user-access-dialog" aria-label="Abrir accesos de ${escape(u.name)}">+</button><div><button type="button" class="access-user-name" data-user-name="${u.id}" aria-haspopup="dialog" aria-controls="user-access-dialog">${escape(u.name)}</button><span class="access-user-login">${escape(u.username)}</span><span class="access-draft-badge" data-user-draft hidden>Cambios pendientes</span></div></div></td><td>${escape((s.payload?.positions||data.roles.filter(r=>u.roles.includes(r.id)).map(r=>r.name)).join(', ')||'Sin puesto')}</td><td><button type="button" data-user="${u.id}" aria-haspopup="dialog" aria-controls="user-access-dialog">Seleccionar accesos</button><span class="access-user-count" data-user-count></span></td></tr>`;
        }).join('')||'<tr><td colspan="3" class="access-empty">No hay usuarios para esta selección.</td></tr>'}</tbody></table>`;
        users.forEach(u=>this.update(this.state(u.id)));
    }
    renderDialog(s){
        if(this.current!==s.id||!this.dialog.open)return;
        const user=this.getData().users.find(u=>u.id===s.id),body=this.dialog.querySelector('[data-user-dialog-content]');
        this.dialog.querySelector('[data-user-dialog-title]').textContent=s.payload?.name||user.name;
        this.dialog.querySelector('[data-user-dialog-description]').textContent='Accesos del usuario · '+user.username;
        body.setAttribute('aria-busy',String(s.loading));
        if(s.editor){if(s.editor.parentElement!==body)body.replaceChildren(s.editor);}
        else {
            const message=document.createElement('p');message.className=s.error?'access-error':'access-muted';message.setAttribute('role','status');message.textContent=s.error?s.message:'Cargando menús y submenús…';body.replaceChildren(message);
            if(s.error){const retry=document.createElement('button');retry.type='button';retry.textContent='Reintentar';retry.addEventListener('click',()=>this.load(s));body.append(retry);}
        }
        this.update(s);
    }
    async toggle(id){
        if(this.current!==null&&this.state(this.current).saving)return;
        if(this.current!==null)this.close();
        const s=this.state(id);this.current=id;s.open=true;
        this.dialog.showModal();this.renderDialog(s);await this.load(s);
    }
    close(){
        if(this.current===null)return;
        const s=this.state(this.current);if(s.saving)return;
        s.open=false;s.error=false;s.message='';
        if(s.matrix&&s.payload){s.matrix.overrides={...clone(s.payload.overrides)};s.matrix.cleared.clear();s.matrix.render();}
        this.current=null;this.dialog.close();this.dialog.querySelector('[data-user-dialog-content]').replaceChildren();
        this.render();this.onChange();this.root.querySelector(`[data-user-name="${s.id}"]`)?.focus({preventScroll:true});
    }
    async load(s){
        const user=this.getData().users.find(u=>u.id===s.id);if(!user||s.loading)return;
        s.loading=true;s.error=false;s.message='';this.render();this.renderDialog(s);
        try{s.payload=await accessRequest(user.url);this.build(s);}
        catch(error){s.error=true;s.message=error.message;}
        finally{s.loading=false;this.render();this.renderDialog(s);this.onChange();}
    }
    build(s,preserveSelection=false){
        const previous=s.matrix;
        if(!s.editor){s.editor=document.createElement('section');s.editor.className='access-user-editor';s.editor.dataset.userEditor=s.id;}
        s.editor.innerHTML=`<div class="access-user-dialog-scroll"><div class="access-user-editor-heading"><div><h3>Menús y permisos</h3><p class="access-muted">Elige qué puede consultar o editar este usuario.</p></div>${this.getData().editable?'':'<span class="access-origin">Solo consulta</span>'}</div><div data-user-access-matrix></div><details class="access-history"><summary>Historial</summary><div>${s.payload.history.length?'<ul>'+s.payload.history.map(h=>`<li>${escape(h.actor_name)} · ${escape(h.created_at)} · ${escape({positions:'Puestos actualizados',reset:'Permisos del puesto restablecidos',create:'Usuario creado',update:'Accesos actualizados'}[h.action]||h.action)}</li>`).join('')+'</ul>':'Sin cambios registrados.'}</div></details></div><div class="access-user-footer"><p role="status" data-user-access-message></p><div><button type="button" data-reload-user-access hidden>Descartar y recargar</button><button type="button" data-cancel-user-access>Cancelar</button><button type="button" class="access-primary" data-save-user-access>Guardar cambios</button></div></div>`;
        s.matrix=new UserAccessMatrix(s.editor.querySelector('[data-user-access-matrix]'),this.getData().tree,s.payload.inherited,s.payload.overrides,this.getData().editable,{collapsed:true,simple:true,cleared:preserveSelection?previous?.cleared:[],onChange:()=>{this.update(s);this.onChange();}});
        if(previous){s.matrix.expanded=new Set(previous.expanded);s.matrix.searchCollapsed=new Set(previous.searchCollapsed);s.matrix.search=previous.search;s.matrix.detailed=previous.detailed;s.matrix.root.querySelector('[data-matrix-details]').textContent=s.matrix.detailed?'Volver a vista sencilla':'Ver controles detallados';s.matrix.root.querySelector('input[type=search]').value=previous.search;s.matrix.render();}
        s.editor.querySelector('[data-save-user-access]').addEventListener('click',()=>this.save(s));
        s.editor.querySelector('[data-cancel-user-access]').addEventListener('click',()=>{
            if(s.saving||s.loading)return;
            this.close();
        });
        s.editor.querySelector('[data-reload-user-access]').addEventListener('click',async()=>{
            if(s.saving||s.loading)return;
            // Only discard the draft after a successful refresh.
            await this.load(s);
        });
        this.update(s);
    }
    update(s){
        const changed=this.dirty(s),row=this.root.querySelector(`[data-user-row="${s.id}"]`);
        if(row){
            row.querySelector('[data-user-draft]').hidden=!changed;
            if(s.matrix){const values=s.matrix.effective(),keys=this.getData().tree.flatMap(leaves).map(l=>l.permission);row.querySelector('[data-user-count]').textContent=`${keys.filter(k=>values[k]?.visible&&values[k]?.read).length} de ${keys.length} submenús`;}
        }
        if(this.current===s.id)this.dialog.querySelector('[data-close-user-access]').disabled=s.saving;
        if(!s.editor)return;
        s.editor.inert=s.saving||s.loading;
        const message=s.editor.querySelector('[data-user-access-message]');
        message.textContent=s.saving?'Guardando accesos…':s.loading?'Actualizando accesos…':s.error?s.message:changed?'Cambios sin guardar para este usuario.':s.message||'Sin cambios pendientes.';
        message.className=s.error?'access-error':!changed&&s.message?'access-success':'access-muted';
        s.editor.querySelector('[data-save-user-access]').disabled=!this.getData().editable||!changed||s.saving||s.loading;
        s.editor.querySelector('[data-cancel-user-access]').disabled=s.saving||s.loading;
        s.editor.querySelector('[data-reload-user-access]').hidden=!s.error;
    }
    async save(s){
        if(s.saving||s.loading||!this.getData().editable||!this.dirty(s))return;
        s.saving=true;s.error=false;this.update(s);
        try{
            const user=this.getData().users.find(u=>u.id===s.id);
            s.payload=await accessRequest(user.url,'PUT',{access:s.matrix.overrides,version:s.payload.version,revision:s.payload.revision});
            s.message='Accesos del usuario guardados.';this.build(s,true);
        }catch(error){s.error=true;s.message=error.message;}
        finally{s.saving=false;this.update(s);this.onChange();}
    }
    refreshClean(){
        this.states.forEach(s=>{
            if(this.dirty(s)||s.loading||s.saving)return;
            if(s.open)this.load(s);
            else{s.editor?.remove();s.editor=null;s.matrix=null;s.payload=null;}
        });
    }
}

function initPermissions(){
    const page=document.querySelector('[data-permissions-page]');if(!page)return;
    let data=JSON.parse(page.querySelector('[data-access-data]').textContent),draft=clone(data.roles),expanded=new Set(),touched=new Set(),tab='roles',search='',filter='all',userRole=null,busy=false;
    const content=page.querySelector('[data-permissions-content]'),message=page.querySelector('[data-permissions-message]'),all=page.querySelector('[data-select-all]');
    const userTree=new UserPermissionTree(()=>data,()=>{if(tab==='users')page.querySelector('[data-permissions-dirty]').textContent=userTree.pending()?userTree.pending()+' usuarios con cambios sin guardar.':'Sin cambios pendientes.';});
    const dirty=()=>draft.filter(r=>(!r.version&&touched.has(r.id))||JSON.stringify(r.access)!==JSON.stringify(data.roles.find(v=>v.id===r.id)?.access));
    const matches=(r,m,l)=>fold(r.name+' '+m.label+' '+l.label).includes(search)&&(filter==='all'||(filter==='enabled')===!!r.access[l.permission]?.visible);
    const matchingKeys=r=>data.tree.flatMap(m=>leaves(m).filter(l=>matches(r,m,l)).map(l=>l.permission));
    const open=mode=>{draft=clone(data.roles);touched.clear();tab=mode;search='';userRole=null;page.querySelector('[data-permissions-search]').value='';message.textContent='';render();};
    const cancel=()=>{if(busy)return;draft=clone(data.roles);touched.clear();message.className='access-muted';message.textContent='Cambios descartados.';render();};
    function render(){
        content.inert=busy;
        page.querySelectorAll('[data-access-tab]').forEach(b=>{const active=b.dataset.accessTab===tab;b.setAttribute('aria-selected',active);b.tabIndex=active?0:-1;});
        page.querySelector('#permissions-workspace').setAttribute('aria-labelledby',`permissions-${tab}-tab`);
        page.querySelector('[data-permissions-heading]').textContent=tab==='roles'?'Permisos por puesto':'Permisos por usuario';
        page.querySelector('[data-permissions-description]').textContent=tab==='roles'?'Despliega cada puesto para configurar sus menús y submenús. Los accesos comienzan en solo lectura.':'Selecciona un usuario para configurar sus menús y permisos.';
        page.querySelector('[data-permissions-search]').placeholder=tab==='roles'?'Buscar puesto, menú o submenú':'Buscar usuario o puesto';
        page.querySelectorAll('[data-expand-all],[data-collapse-all],[data-permissions-filter],.access-select-all,[data-roles-help],[data-cancel-permissions]').forEach(e=>e.hidden=tab!=='roles');
        page.querySelector('[data-save-permissions]').hidden=tab!=='roles';
        page.querySelector('[data-save-permissions]').disabled=busy||!data.editable||!dirty().length;
        page.querySelector('[data-permissions-dirty]').textContent=dirty().length?`${dirty().length} puestos con cambios sin guardar.`:'Sin cambios pendientes.';
        content.classList.toggle('access-users-workspace',tab==='users');
        if(tab==='users'){
            userTree.show(content,search,userRole);
            page.querySelector('[data-permissions-dirty]').textContent=userTree.pending()?userTree.pending()+' usuarios con cambios sin guardar.':'Sin cambios pendientes.';
            return;
        }
        const state=[];const checkbox=(rid,keys,label)=>{let n=keys.filter(k=>draft.find(r=>r.id===rid).access[k]?.visible).length;let id=state.push(n>0&&n<keys.length)-1;return `<input type="checkbox" data-role="${rid}" data-keys="${escape(keys.join('|'))}" data-partial="${id}" aria-label="${escape(label)}" ${n===keys.length&&n?'checked':''} ${!keys.length||!data.editable?'disabled':''}>`;};
        const expander=(key,label,isOpen)=>`<button type="button" class="access-expander" data-expand="${key}" aria-expanded="${!!isOpen}" aria-label="Desplegar ${escape(label)}">${isOpen?'−':'+'}</button>`;
        let rows='',allKeys=[];
        draft.forEach(r=>{const keys=matchingKeys(r);if(!keys.length)return;allKeys.push(...keys.map(k=>[r.id,k]));const openRole=search||expanded.has(String(r.id));const users=data.users.filter(u=>u.roles.includes(r.id)).length;
            rows+=`<tr class="access-role"><td><div class="access-node">${expander(r.id,r.name,openRole)}${checkbox(r.id,keys,r.name)}<span>${escape(r.name)}</span></div></td><td class="access-state">${keys.filter(k=>r.access[k]?.visible).length} de ${keys.length} submenús${r.lastChange?`<br><small>${escape(r.lastChange.actor_name)} · ${escape(r.lastChange.created_at)}</small>`:''}</td><td class="access-center">${users}</td><td><button type="button" data-role-users="${r.id}">Ver usuarios</button></td></tr>`;
            if(openRole)data.tree.forEach(m=>{const items=leaves(m).filter(l=>matches(r,m,l));if(!items.length)return;const key=r.id+':'+m.permission,isOpen=search||expanded.has(key);
                if(m.children)rows+=`<tr class="access-menu"><td><div class="access-node" style="padding-left:23px">${expander(key,m.label,isOpen)}${checkbox(r.id,items.map(l=>l.permission),r.name+' / '+m.label)}<span>${escape(m.label)}</span></div></td><td class="access-state">${items.filter(l=>r.access[l.permission]?.visible).length} de ${items.length} habilitados</td><td></td><td></td></tr>`;
                if(!m.children||isOpen)items.forEach(l=>{rows+=`<tr><td><div class="access-node" style="padding-left:${m.children?67:44}px">${checkbox(r.id,[l.permission],r.name+' / '+l.label)}<span>${escape(l.label)}</span></div></td><td class="access-state">${r.access[l.permission]?.visible?'Habilitado · Solo lectura':'Sin acceso'}</td><td></td><td></td></tr>`;});
            });
        });
        content.innerHTML=`<table class="access-tree" data-disable-column-filters><thead><tr><th>Puesto / Menú / Submenú</th><th>Accesos habilitados</th><th>Usuarios</th><th>Acciones</th></tr></thead><tbody>${rows||'<tr><td colspan="4" class="access-empty">No hay resultados.</td></tr>'}</tbody></table>`;
        content.querySelectorAll('[data-partial]').forEach(e=>e.indeterminate=state[e.dataset.partial]);
        const n=allKeys.filter(([id,k])=>draft.find(r=>r.id===id).access[k]?.visible).length;all.checked=n>0&&n===allKeys.length;all.indeterminate=n>0&&n<allKeys.length;all.disabled=!data.editable||!allKeys.length;
    }
    page.querySelector('[data-cancel-permissions]').addEventListener('click',cancel);
    page.querySelectorAll('[data-access-tab]').forEach(b=>{
        b.addEventListener('click',()=>{tab=b.dataset.accessTab;userRole=null;search='';page.querySelector('[data-permissions-search]').value='';render();});
        b.addEventListener('keydown',e=>{if(!['ArrowLeft','ArrowRight','Home','End'].includes(e.key))return;e.preventDefault();const next=page.querySelector(`[data-access-tab="${e.key==='Home'?'roles':e.key==='End'?'users':tab==='roles'?'users':'roles'}"]`);next.click();next.focus();});
    });
    page.querySelector('[data-permissions-search]').addEventListener('input',e=>{search=fold(e.target.value);render();});
    page.querySelector('[data-permissions-filter]').addEventListener('change',e=>{filter=e.target.value;render();});
    page.querySelector('[data-expand-all]').addEventListener('click',()=>{draft.forEach(r=>{expanded.add(String(r.id));data.tree.forEach(m=>expanded.add(r.id+':'+m.permission));});render();});
    page.querySelector('[data-collapse-all]').addEventListener('click',()=>{expanded.clear();render();});
    all.addEventListener('change',()=>{if(busy)return;draft.forEach(r=>matchingKeys(r).forEach(k=>{touched.add(r.id);r.access[k]={visible:all.checked,read:all.checked,edit:false};}));render();});
    content.addEventListener('change',e=>{if(e.target.dataset.role&&data.editable&&!busy){const r=draft.find(r=>r.id===Number(e.target.dataset.role));touched.add(r.id);e.target.dataset.keys.split('|').forEach(k=>r.access[k]={visible:e.target.checked,read:e.target.checked,edit:false});render();}});
    content.addEventListener('click',async e=>{
        const expand=e.target.closest('[data-expand]');if(expand){const k=expand.dataset.expand;expanded.has(k)?expanded.delete(k):expanded.add(k);render();}
        const view=e.target.closest('[data-role-users]');if(view){if(dirty().length){message.textContent='Acepta o cancela los cambios del puesto antes de ajustar usuarios.';return;}tab='users';userRole=Number(view.dataset.roleUsers);search='';page.querySelector('[data-permissions-search]').value='';render();}
        if(e.target.closest('[data-all-users]')){userRole=null;render();}
    });
    page.querySelector('[data-save-permissions]').addEventListener('click',async()=>{busy=true;render();message.textContent='Guardando…';try{data=await accessRequest(data.saveUrl,'PUT',{roles:dirty()});draft=clone(data.roles);userTree.refreshClean();message.className='access-success';message.textContent='Permisos guardados. Los usuarios heredan estos accesos.';}catch(err){message.className='access-error';message.textContent=err.message;}finally{busy=false;render();}});
    open(new URLSearchParams(location.search).get('tab')==='users'?'users':'roles');
    const requestedRole=Number(new URLSearchParams(location.search).get('role'));if(requestedRole){expanded.add(String(requestedRole));render();content.querySelector(`[data-expand="${requestedRole}"]`)?.scrollIntoView({block:'center'});}
    const requestedUser=Number(new URLSearchParams(location.search).get('user'));if(requestedUser){tab='users';render();content.querySelector(`[data-user="${requestedUser}"]`)?.click();}
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initPermissions);else initPermissions();
