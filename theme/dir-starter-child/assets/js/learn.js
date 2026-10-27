/* 0.3.35 Learn golf: drills, calculators and 3-question checks. Progress saved on this device only; nothing is sent anywhere. */
(function(){'use strict';
var d=document,K='gq_learn_v1',P;try{P=JSON.parse(localStorage.getItem(K))||{}}catch(e){P={}}
function save(){try{localStorage.setItem(K,JSON.stringify(P))}catch(e){}}
function all(s,r){return[].slice.call((r||d).querySelectorAll(s))}
/* hub: progress */
var cards=all('.gq-cards a[data-lesson]');if(cards.length){var n=0;cards.forEach(function(a){var x=P[a.getAttribute('data-lesson')],st=a.querySelector('.gl-st');if(x){n+=x.done?1:0;st.textContent=x.done?'✓ Done, '+x.s+' of 3':'Started';a.classList.toggle('is-done',!!x.done)}});
 var pg=d.querySelector('.gl-prog-all');if(pg)pg.textContent=n?'You have finished '+n+' of '+cards.length+' lessons on this device.':''}
/* hot spots and pick drills */
all('.gl-fig').forEach(function(f){var notes=f.parentNode.querySelector('.gl-notes'),pick=f.classList.contains('gl-pick');f.parentNode.classList.add('is-js');
 all('.gl-spot',f).forEach(function(b){b.onclick=function(){var i=b.getAttribute('data-i');all('li',notes).forEach(function(li){if(li.getAttribute('data-i')===i){li.classList.add('on');if(pick)li.classList.add(b.getAttribute('data-ok')==='1'?'ok':'no')}else if(pick)li.classList.remove('on')});
  if(pick){var ok=b.getAttribute('data-ok')==='1';b.classList.add(ok?'ok':'no');b.querySelector('span').textContent=(ok?'✓ ':'✗ ')+b.querySelector('span').textContent.replace(/^[✓✗] /,'')}else b.classList.add('seen');b.setAttribute('aria-describedby','')}})});
/* calculators */
all('.gl-calc').forEach(function(c){var t=c.getAttribute('data-calc'),o=c.querySelector('.gl-out');function v(k){return+c.querySelector('[data-k="'+k+'"]').value||0}
 function run(){if(t==='score'){o.textContent='Your score for the hole: '+(v('s')+v('p'))+' ('+v('s')+' strokes + '+v('p')+' penalty)'}else{var df=v('s')-v('par'),pt=Math.max(0,2-df),w=df===0?'par':df>0?df+' over par':(-df)+' under par';o.textContent=v('s')+' on a par '+v('par')+' is '+w+': '+pt+' Stableford '+(pt===1?'point':'points')}}
 all('input,select',c).forEach(function(i){i.addEventListener('input',run)});run()});
/* 3-question check */
var ck=d.querySelector('.gl-check');if(ck){var id=ck.getAttribute('data-lesson'),qs=all('.gq-q',ck),got=0,ans=0,res=ck.querySelector('.gl-res');P[id]=P[id]||{s:0};save();
 qs.forEach(function(q){var a=+q.getAttribute('data-a'),det=q.querySelector('.gq-ans');det.hidden=true;all('.gq-opt',q).forEach(function(b){b.disabled=false;b.onclick=function(){if(q.classList.contains('done'))return;q.classList.add('done');var ok=+b.getAttribute('data-i')===a;if(ok)got++;ans++;
  all('.gq-opt',q).forEach(function(x){x.disabled=true;var c=+x.getAttribute('data-i')===a;if(c){x.classList.add('ok');x.insertAdjacentHTML('beforeend',' <span class="gq-mk">✓ Right answer</span>')}else if(x===b){x.classList.add('no');x.insertAdjacentHTML('beforeend',' <span class="gq-mk">✗ Your answer</span>')}});
  det.hidden=false;det.open=true;det.querySelector('summary').hidden=true;
  if(ans===qs.length){P[id]={s:Math.max(got,P[id].s||0),done:1};save();res.textContent=(got===qs.length?'✓ All 3 right! ':'You got '+got+' of 3. ')+'Lesson marked as done on this device.'}}})})}
})();
