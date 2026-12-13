import {UserAccessMatrix, accessRequest, escape} from './menu-access';

function init(){
    const form=document.querySelector('[data-personnel-create-form]');if(!form?.dataset.accessPreview)return;
    const modal=form.closest('dialog'),body=form.querySelector('.personnel-create-body'),save=form.querySelector('[data-save-personnel]');
    let step=0,matrix=null,revision='',positionsKey='',loading=false;
    modal.classList.add('access-ui');form.dataset.wizardStep='0';
    const steps=document.createElement('nav');steps.className='access-steps';steps.setAttribute('aria-label','Pasos para crear usuario');steps.innerHTML='<span>1. Datos y puestos</span><span>2. Accesos</span><span>3. Revisión</span>';body.before(steps);
    const panel=document.createElement('section');panel.className='access-wizard-panel';panel.hidden=true;panel.innerHTML='<div data-wizard-matrix></div><div data-wizard-review hidden></div>';body.after(panel);
    const footer=document.createElement('div');footer.className='access-wizard-footer';footer.innerHTML='<button type="button" data-wizard-back hidden>Anterior</button><div><button type="button" data-wizard-cancel>Cancelar</button><button type="button" class="access-primary" data-wizard-next>Siguiente: Accesos</button></div>';form.append(footer);footer.lastElementChild.append(save);save.hidden=true;save.className='access-primary';save.querySelector('span').textContent='Crear usuario';
    const topActions=form.querySelector('.personnel-create-header-actions');topActions.innerHTML='<button type="button" data-wizard-close aria-label="Cerrar nuevo usuario">×</button>';
    const notice=document.createElement('p');notice.className='access-error';notice.setAttribute('role','status');notice.style.padding='0 20px';footer.before(notice);
    const hidden={};for(const name of ['access_overrides','access_revision','access_reviewed']){let el=document.createElement('input');el.type='hidden';el.name=name;form.append(el);hidden[name]=el;}
    const selected=()=>Array.from(form.querySelectorAll('[name="positions[]"]:checked')).map(el=>el.value).sort();
    const go=value=>{step=value;form.dataset.wizardStep=String(step);body.hidden=step!==0;panel.hidden=step===0;panel.querySelector('[data-wizard-matrix]').hidden=step!==1;panel.querySelector('[data-wizard-review]').hidden=step!==2;steps.querySelectorAll('span').forEach((e,i)=>{if(i===step)e.setAttribute('aria-current','step');else e.removeAttribute('aria-current');});footer.querySelector('[data-wizard-back]').hidden=step===0;footer.querySelector('[data-wizard-next]').hidden=step===2;footer.querySelector('[data-wizard-next]').textContent=step===0?'Siguiente: Accesos':'Siguiente: Revisión';save.hidden=step!==2;hidden.access_reviewed.value=step===2?'1':'0';notice.textContent='';};
    async function next(){
        if(loading)return;
        if(step===0){
            const invalid=Array.from(body.querySelectorAll('input,select,textarea')).find(el=>!el.checkValidity());if(invalid){invalid.reportValidity();return;}
            if(!selected().length){notice.textContent='Selecciona al menos un puesto.';return;}
            loading=true;const button=footer.querySelector('[data-wizard-next]');button.disabled=true;
            try{const query=new URLSearchParams();selected().forEach(p=>query.append('positions[]',p));const data=await accessRequest(form.dataset.accessPreview+'?'+query);const key=JSON.stringify(selected());const overrides=matrix&&positionsKey===key?matrix.overrides:{};matrix=new UserAccessMatrix(panel.querySelector('[data-wizard-matrix]'),data.tree,data.inherited,overrides,data.editable);revision=data.revision;positionsKey=key;go(1);}catch(e){notice.textContent=e.message;}finally{loading=false;button.disabled=false;}
        }else if(step===1){
            panel.querySelector('[data-wizard-review]').innerHTML=`<div class="access-user-summary"><strong>${escape(form.elements.first_name.value+' '+form.elements.paternal_surname.value)}</strong><span>${escape(form.elements.username.value)}</span><span>${escape(selected().join(', '))}</span></div>${matrix.review()}`;
            hidden.access_overrides.value=JSON.stringify(matrix.overrides);hidden.access_revision.value=revision;go(2);
        }
    }
    footer.querySelector('[data-wizard-next]').addEventListener('click',next);footer.querySelector('[data-wizard-back]').addEventListener('click',()=>go(step-1));
    [footer.querySelector('[data-wizard-cancel]'),topActions.querySelector('[data-wizard-close]')].forEach(b=>b.addEventListener('click',()=>modal.close()));
    form.addEventListener('invalid',()=>{if(step!==0)go(0);},true);
    form.addEventListener('submit',e=>{if(step!==2){e.preventDefault();e.stopImmediatePropagation();next();}else{hidden.access_overrides.value=JSON.stringify(matrix.overrides);hidden.access_revision.value=revision;}},true);
    modal.addEventListener('close',()=>{form.reset();matrix=null;revision='';positionsKey='';save.disabled=false;save.querySelector('span').textContent='Crear usuario';go(0);});go(0);
    if(new URLSearchParams(location.search).get('newUser')==='1')document.querySelector('[data-open-personnel-create]')?.click();
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
