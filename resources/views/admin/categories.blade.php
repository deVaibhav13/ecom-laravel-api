<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Categories · {{ config('app.name') }}</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f5f6f8;color:#203041;font:15px/1.5 system-ui}
header{background:#142e39;color:white;padding:18px 5%;display:flex;align-items:center;justify-content:space-between}
main{max-width:940px;margin:40px auto;padding:0 18px}
form,article{background:white;border:1px solid #dbe1e7;border-radius:14px;padding:22px;margin:14px 0}
form{max-width:420px;margin:8vh auto}label{display:block;margin-bottom:18px}
input,button{font:inherit;border-radius:7px;padding:9px 12px;border:1px solid #b9c6cd}input{max-width:100%;width:100%;background:white;color:inherit}
button{cursor:pointer;background:#09685e;color:white;border:none;font-weight:600}button:disabled{opacity:.5;cursor:wait}
h1{margin:0;font-size:26px}p,small{color:#526575}small{display:block}
.row{display:grid;grid-template-columns:minmax(0,1fr) 100px 86px 78px;gap:12px;align-items:center;padding:12px 0;border-bottom:1px solid #e6eaf0}
.row:last-child{border:none}.parent{font-weight:700}.child{padding-left:14px;overflow-wrap:anywhere}
.toggle{background:#e2f4ed;color:#14664c}.off{background:#edf0f4;color:#475869}
#notice{position:sticky;top:8px;background:#fff1cd;color:#523908;padding:10px;border-radius:8px;z-index:1}
#notice:empty{display:none}
@media(max-width:600px){article{padding:12px}.row{grid-template-columns:1fr 1fr 1fr;gap:7px}.row>div{grid-column:1/-1}.row input{width:100%}header{gap:12px}}
</style>
</head>
<body>
<header><strong>{{ config('app.name') }}</strong><button id="logout" hidden>Sign out</button></header>
<main>
<div role="status" id="notice"></div>
<form id="login" method="post">
<h1>Admin sign in</h1><p>Manage category order and visibility.</p>
<label>Email<input required type="email" autocomplete="username" id="email"></label>
<label>Password<input required type="password" autocomplete="current-password" id="password"></label>
<button>Sign in</button>
</form>
<section id="panel" hidden>
<h1>Categories</h1>
<p>Lower numbers appear first. Save each number after editing. Hide or Show takes effect immediately. Hiding a parent hides its entire branch.</p>
<input type="search" id="search" placeholder="Search categories" aria-label="Search categories">
<div id="list"></div>
</section>
</main>
<script>
const el=id=>document.getElementById(id);
let token='', categories=[], busy=false;
function reset(){
    token=''; categories=[]; el('list').replaceChildren(); el('search').value='';
    el('login').hidden=false; el('panel').hidden=el('logout').hidden=true;
}
async function api(path,method='GET',data){
    const headers={Accept:'application/json','ngrok-skip-browser-warning':'true'};
    if(token) headers.Authorization='Bearer '+token;
    if(data) headers['Content-Type']='application/json';
    const res=await fetch('/api/v1/'+path,{method,headers,body:JSON.stringify(data),cache:'no-store'});
    if(res.status===401) reset();
    const result=await res.json();
    if(!res.ok) throw Error(result.message||'Request failed');
    return result;
}
async function run(action){
    if(busy)return;
    busy=true; el('notice').textContent='';
    document.querySelectorAll('button').forEach(b=>b.disabled=true);
    try{await action()}catch(error){el('notice').textContent=error.message}
    finally{busy=false;document.querySelectorAll('button').forEach(b=>b.disabled=false)}
}
async function load(){
    const rows=[];
    for(let page=1;;page++){
        const result=await api('admin/categories?per_page=100&page='+page);
        rows.push(...result.data);
        if(page>=result.meta.last_page)break;
    }
    categories=rows;
    el('panel').hidden=false;
    render();
}
function update(row,data){
    run(async()=>{
        await api('admin/categories/'+row.id,'PATCH',data);
        await load();
        el('notice').textContent=row.name+' updated.';
    });
}
function render(){
    const query=el('search').value.trim().toLowerCase();
    const list=el('list');list.replaceChildren();
    function branch(row,group,depth,showAll){
        const match=showAll||row.name.toLowerCase().includes(query);
        const entry=document.createElement('div');
        entry.className='row';
        const label=document.createElement('div');
        label.className=depth?'child':'parent';
        label.style.paddingLeft=Math.min(5,depth)*14+'px';
        label.textContent=(depth?'↳ ':'')+row.name;
        const status=document.createElement('small');
        status.textContent=row.is_visible?'Visible':row.is_active?'Hidden by parent':'Hidden';
        label.append(status);
        const order=document.createElement('input');
        order.type='number';order.min=0;order.max=2147483647;order.required=true;
        order.value=row.sort_order;order.setAttribute('aria-label','Sort order for '+row.name);
        const save=document.createElement('button');save.textContent='Save';
        save.onclick=()=>{if(order.reportValidity())update(row,{sort_order:order.valueAsNumber})};
        const toggle=document.createElement('button');
        toggle.className=row.is_active?'toggle':'off';
        toggle.textContent=row.is_active?'Hide':'Show';
        toggle.onclick=()=>update(row,{is_active:!row.is_active});
        entry.append(label,order,save,toggle);group.append(entry);
        let keep=match;
        for(const child of categories.filter(c=>c.parent_id===row.id)){
            if(branch(child,group,depth+1,match))keep=true;
        }
        if(!keep)entry.remove();
        return keep;
    }
    for(const root of categories.filter(c=>c.parent_id===null)){
        const group=document.createElement('article');
        if(branch(root,group,0,false))list.append(group);
    }
    if(!list.children.length)list.textContent='No categories found.';
}
el('search').oninput=render;
el('login').onsubmit=event=>{
    event.preventDefault();
    run(async()=>{
        const result=await api('auth/login','POST',{email:el('email').value,password:el('password').value,panel:'admin'});
        token=result.token;el('login').reset();el('login').hidden=true;el('logout').hidden=false;
        await load();
    });
};
el('logout').onclick=()=>run(async()=>{await api('auth/logout','POST');reset()});
</script>
</body>
</html>
