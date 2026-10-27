/* 0.3.35 Guess the course: one checked UK golf course per UK day, the same for everyone. Device-only stats; nothing is sent anywhere. */
(function(){'use strict';
var d=document,$=function(i){return d.getElementById(i)},G=window.GQ||{},MAX=6,EPOCH=Date.UTC(2026,9,27),K='gq_gg_v1';
var RM=window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches;
function ukDay(){var o={};try{new Intl.DateTimeFormat('en-GB',{timeZone:'Europe/London',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date()).forEach(function(x){o[x.type]=+x.value})}catch(e){var n=new Date();o={year:n.getFullYear(),month:n.getMonth()+1,day:n.getDate()}}return Math.round((Date.UTC(o.year,o.month-1,o.day)-EPOCH)/864e5)}
var DAY=ukDay(),NO=DAY+1,S;try{S=JSON.parse(localStorage.getItem(K))||{}}catch(e){S={}}S.days=S.days||{};S.dist=S.dist||[0,0,0,0,0,0,0];
Object.keys(S.days).forEach(function(k){if(+k<DAY-60)delete S.days[k]});var T=S.days[DAY]||{g:[]};S.days[DAY]=T;
function save(){try{localStorage.setItem(K,JSON.stringify(S))}catch(e){}}
var ac=null;function beep(f,t){if(!S.snd)return;try{ac=ac||new(window.AudioContext||window.webkitAudioContext)();var o=ac.createOscillator(),g=ac.createGain();o.type='triangle';o.frequency.value=f;g.gain.value=.06;g.gain.exponentialRampToValueAtTime(.0001,ac.currentTime+t);o.connect(g);g.connect(ac.destination);o.start();o.stop(ac.currentTime+t)}catch(e){}}
var snd=d.querySelector('[data-snd]');function sndUI(){snd.textContent=S.snd?'🔊':'🔇';snd.setAttribute('aria-pressed',S.snd?'true':'false');snd.setAttribute('aria-label',S.snd?'Sound on':'Sound off')}
sndUI();snd.onclick=function(){S.snd=!S.snd;save();sndUI();beep(660,.1)};
function dlg(el){return{open:function(){el.showModal?el.showModal():el.setAttribute('open','')},close:function(){el.close?el.close():el.removeAttribute('open')}}}
var how=dlg($('gq-how')),st=dlg($('gg-stats'));d.querySelector('[data-how]').onclick=how.open;
[].forEach.call(d.querySelectorAll('.gq-dlg [data-close]'),function(b){b.onclick=function(){dlg(b.closest('dialog')).close();S.seen=1;save()}});
$('gg-st').onclick=function(){stats();st.open()};
var C=[],NAT=[],A=null,byId={},q=$('gg-q'),list=$('gg-list'),go=$('gg-go'),rows=$('gg-rows'),sel=null,act=-1;
function rnd(n){n=(n+0x6D2B79F5)|0;var t=Math.imul(n^n>>>15,1|n);t=t+Math.imul(t^t>>>7,61|t)^t;return((t^t>>>14)>>>0)/4294967296}
function mi(a,b){var R=3958.8,r=Math.PI/180,x=(b[8]-a[8])*r,y=(b[9]-a[9])*r,h=Math.sin(x/2)*Math.sin(x/2)+Math.cos(a[8]*r)*Math.cos(b[8]*r)*Math.sin(y/2)*Math.sin(y/2);return 2*R*Math.asin(Math.sqrt(h))}
function dir(a,b){var r=Math.PI/180,y=Math.sin((b[9]-a[9])*r)*Math.cos(b[8]*r),x=Math.cos(a[8]*r)*Math.sin(b[8]*r)-Math.sin(a[8]*r)*Math.cos(b[8]*r)*Math.cos((b[9]-a[9])*r),br=(Math.atan2(y,x)/r+360)%360,i=Math.round(br/45)%8;return[['↑','N','⬆️'],['↗','NE','↗️'],['→','E','➡️'],['↘','SE','↘️'],['↓','S','⬇️'],['↙','SW','↙️'],['←','W','⬅️'],['↖','NW','↖️']][i]}
function cmpN(g,a){return g===a?['✓','ok','match']:a>g?['↑','hi','mystery has more']:['↓','lo','mystery has fewer']}
function clues(g){var m=mi(g,A),win=g[0]===A[0],dr=dir(g,A),cty=g[3]===A[3]?['✓','ok','same county']:g[4]===A[4]?['≈','near','same nation, different county']:['✗','no','different nation'];
 return{win:win,dist:win?['✓ Found it','ok']:[Math.round(m)+' mi '+dr[0]+' '+dr[1]+(m<=25?' ★':''),m<=25?'near':'no'],em:win?'🟩':dr[2],cty:cty,h:cmpN(g[5],A[5]),c:cmpN(g[6],A[6]),l:g[7]===A[7]?['✓','ok','match']:['✗','no','no match']}}
function cell(t,c,lab){return'<span role="cell" class="gg-c '+c+'"'+(lab?' aria-label="'+lab+'"':'')+'>'+t+'</span>'}
function esc(s){return String(s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})}
function render(){var h='';T.g.forEach(function(id){var g=byId[id];if(!g)return;var k=clues(g);
 h+='<div class="gg-tr'+(k.win?' is-win':'')+'" role="row">'+cell('<b>'+esc(g[1])+'</b><small>'+esc(g[2]+', '+g[3])+'</small>','gg-n')+cell(k.dist[0],k.dist[1])+cell(k.cty[0]+' <small>'+esc(g[3])+'</small>',k.cty[1],k.cty[2]+': '+g[3])+cell(k.h[0]+' '+g[5],k.h[1],g[5]+' holes, '+k.h[2])+cell(k.c[0]+' '+g[6],k.c[1],g[6]+' courses, '+k.c[2])+cell(k.l[0]+' '+(g[7]?'Yes':'No'),k.l[1],'links '+(g[7]?'yes':'no')+', '+k.l[2])+'</div>'});
 rows.innerHTML=h;var n=MAX-T.g.length;$('gg-left').textContent=done()?'':n+' of '+MAX+' guesses left'}
function done(){return T.won!=null}
function norm(s){return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/[^a-z0-9 ]/g,' ').replace(/\s+/g,' ').trim()}
function suggest(){var v=norm(q.value),out=[];sel=null;act=-1;if(v.length<2){list.hidden=true;q.setAttribute('aria-expanded','false');return}
 for(var i=0;i<C.length&&out.length<8;i++){var c=C[i];if(T.g.indexOf(c[0])<0&&(c.n.indexOf(v)===0||c.n.indexOf(' '+v)>=0||c.t.indexOf(v)===0))out.push(c)}
 list.innerHTML=out.map(function(c,i){return'<li role="option" id="gg-o'+i+'" data-id="'+c[0]+'" aria-selected="false"><b>'+esc(c[1])+'</b> <small>'+esc(c[2]+', '+c[3])+'</small></li>'}).join('')||'<li class="gg-none">No checked course matches that name</li>';
 list.hidden=false;q.setAttribute('aria-expanded','true')}
function pick(id){sel=byId[id];q.value=sel[1];list.hidden=true;q.setAttribute('aria-expanded','false');go.disabled=false;go.focus()}
list.addEventListener('click',function(e){var li=e.target.closest('li[data-id]');if(li)pick(+li.getAttribute('data-id'))});
q.addEventListener('input',function(){go.disabled=true;suggest()});
q.addEventListener('keydown',function(e){var o=list.querySelectorAll('li[data-id]');if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();if(!o.length)return;act=(act+(e.key==='ArrowDown'?1:-1)+o.length)%o.length;[].forEach.call(o,function(x,i){x.setAttribute('aria-selected',i===act?'true':'false')});q.setAttribute('aria-activedescendant','gg-o'+act)}else if(e.key==='Enter'){e.preventDefault();if(act>=0&&o[act])pick(+o[act].getAttribute('data-id'));else if(sel)guess();else if(o.length===1)pick(+o[0].getAttribute('data-id'))}else if(e.key==='Escape'){list.hidden=true}});
go.onclick=guess;
function guess(){if(done()||!sel)return;T.g.push(sel[0]);var k=clues(sel);sel=null;q.value='';go.disabled=true;
 if(k.win){T.won=1;beep(880,.15);setTimeout(function(){beep(1320,.25)},140)}else{beep(k.dist[1]==='near'?520:330,.15);if(T.g.length>=MAX)T.won=0}
 if(done()){S.played=(S.played||0)+1;if(T.won){S.wins=(S.wins||0)+1;S.dist[T.g.length-1]++;S.streak=(S.last===DAY-1?(S.streak||0):0)+1;S.last=DAY;S.max=Math.max(S.max||0,S.streak)}else{S.dist[6]++;S.streak=0}}
 save();render();if(done())finish();else q.focus()}
function grid(){return T.g.map(function(id){var k=clues(byId[id]),e=function(x){return x[1]==='ok'?'🟩':x[1]==='near'?'🟨':x[1]==='no'?'⬜':x[0]==='↑'?'⬆️':'⬇️'};return k.em+e(k.cty)+e(k.h)+e(k.c)+e(k.l)}).join('\n')}
function finish(){q.disabled=true;go.disabled=true;var el=$('gg-done'),u=G.home+'?p='+A[0];
 el.innerHTML='<h2>'+(T.won?'✓ Well played! You found it in '+T.g.length+'.':'Today’s course was…')+'</h2><p class="gg-ans"><a href="'+esc(u)+'"><b>'+esc(A[1])+'</b></a> in '+esc(A[2]+', '+A[3])+'. '+A[5]+' holes'+(A[6]>1?', '+A[6]+' courses':'')+(A[7]?', links':'')+'.</p><pre class="gg-grid" aria-label="Your result as emoji">'+grid()+'</pre><p><button type="button" class="gq-btn" id="gg-share">Share result</button> <button type="button" class="gq-btn gq-btn2" id="gg-st2">Stats</button></p><p class="gq-meta" id="gg-msg" role="status"></p><p class="gq-meta">New course at midnight UK time.</p>';
 el.hidden=false;$('gg-st2').onclick=function(){stats();st.open()};$('gg-share').onclick=share;var h=el.querySelector('h2');h.setAttribute('tabindex','-1');h.focus({preventScroll:RM})}
function share(){var t='Guess the course #'+NO+' '+(T.won?T.g.length:'X')+'/'+MAX+'\n'+grid()+'\n'+G.site,m=$('gg-msg');
 if(navigator.share){navigator.share({text:t}).catch(function(){})}else if(navigator.clipboard){navigator.clipboard.writeText(t).then(function(){m.textContent='Copied! Paste it to share.'},function(){m.textContent=t})}else m.textContent=t}
function stats(){var p=S.played||0,w=S.wins||0,cur=(S.last===DAY||S.last===DAY-1)?(S.streak||0):0,mx=Math.max.apply(null,S.dist.concat(1));
 var b='<ul class="gg-sts"><li><b>'+p+'</b>played</li><li><b>'+(p?Math.round(w/p*100):0)+'%</b>won</li><li><b>'+cur+'</b>streak</li><li><b>'+(S.max||0)+'</b>best streak</li></ul><h3>Guesses</h3><ol class="gg-bars">';
 for(var i=0;i<7;i++)b+='<li><span>'+(i<6?i+1:'X')+'</span><span class="gg-bar" style="width:'+Math.max(8,S.dist[i]/mx*100)+'%">'+S.dist[i]+'</span></li>';
 $('gg-stbody').innerHTML=b+'</ol><p class="gq-meta">Saved on this device only.</p>'}
fetch(G.data,{credentials:'omit'}).then(function(r){return r.json()}).then(function(j){C=j.c;NAT=j.nations;C.forEach(function(c){c.n=norm(c[1]);c.t=norm(c[2]);byId[c[0]]=c});
 A=C[Math.floor(rnd(DAY*7919+13)*C.length)];$('gg-no').textContent='#'+NO;$('gg-hint').textContent='Today’s course is in '+NAT[A[4]]+'.';
 T.g=T.g.filter(function(id){return byId[id]});render();if(done())finish();else{q.disabled=false;q.placeholder='Start typing a course name'}if(!S.seen)how.open()
}).catch(function(){$('gg-left').textContent='Sorry, today’s puzzle didn’t load. Please refresh the page.'});
})();
