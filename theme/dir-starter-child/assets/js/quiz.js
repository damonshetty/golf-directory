/* 0.3.35 Golf quizzes: one question at a time, instant feedback with source. Device-only storage; nothing is sent anywhere. */
(function(){'use strict';
var d=document,W=d.querySelector('.gq-quiz');if(!W)return;
var K='gq_v1',S;try{S=JSON.parse(localStorage.getItem(K))||{}}catch(e){S={}}S.best=S.best||{};
function save(){try{localStorage.setItem(K,JSON.stringify(S))}catch(e){}}
var RM=window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches;
var ac=null;function beep(f,t){if(!S.snd)return;try{ac=ac||new(window.AudioContext||window.webkitAudioContext)();var o=ac.createOscillator(),g=ac.createGain();o.type='triangle';o.frequency.value=f;g.gain.value=.06;g.gain.exponentialRampToValueAtTime(.0001,ac.currentTime+t);o.connect(g);g.connect(ac.destination);o.start();o.stop(ac.currentTime+t)}catch(e){}}
var snd=d.querySelector('[data-snd]'),how=d.getElementById('gq-how'),hb=d.querySelector('[data-how]');
function sndUI(){snd.textContent=S.snd?'🔊':'🔇';snd.setAttribute('aria-pressed',S.snd?'true':'false');snd.setAttribute('aria-label',S.snd?'Sound on':'Sound off')}
snd.hidden=false;hb.hidden=false;sndUI();snd.onclick=function(){S.snd=!S.snd;save();sndUI();beep(660,.1)};
function openHow(){if(how.showModal)how.showModal();else how.setAttribute('open','')}
hb.onclick=openHow;how.querySelector('[data-close]').onclick=function(){how.close?how.close():how.removeAttribute('open');S.seen=1;save()};
var id=W.getAttribute('data-quiz'),qs=[].slice.call(W.querySelectorAll('.gq-q')),N=qs.length,i=0,score=0,prog=W.querySelector('.gq-prog'),end=W.querySelector('.gq-end');
W.classList.add('is-js');
qs.forEach(function(q,k){var ul=q.querySelector('.gq-opts'),bs=[].slice.call(ul.children);
 for(var j=bs.length-1;j>0;j--){var r=Math.floor(Math.random()*(j+1)),t=bs[j];bs[j]=bs[r];bs[r]=t}bs.forEach(function(b){ul.appendChild(b)});
 var a=+q.getAttribute('data-a'),det=q.querySelector('.gq-ans');det.hidden=true;
 [].forEach.call(q.querySelectorAll('.gq-opt'),function(b){b.disabled=false;b.onclick=function(){
  if(q.classList.contains('done'))return;q.classList.add('done');var ok=+b.getAttribute('data-i')===a;if(ok)score++;
  [].forEach.call(q.querySelectorAll('.gq-opt'),function(x){x.disabled=true;var c=+x.getAttribute('data-i')===a;if(c){x.classList.add('ok');x.insertAdjacentHTML('beforeend',' <span class="gq-mk">✓ Right answer</span>')}else if(x===b){x.classList.add('no');x.insertAdjacentHTML('beforeend',' <span class="gq-mk">✗ Your answer</span>')}});
  var fb=d.createElement('p');fb.className='gq-fb '+(ok?'ok':'no');fb.setAttribute('role','status');fb.textContent=ok?'✓ Correct!':'✗ Not quite.';det.parentNode.insertBefore(fb,det);
  det.hidden=false;det.open=true;det.querySelector('summary').hidden=true;beep(ok?880:300,.15);
  var nx=d.createElement('button');nx.type='button';nx.className='gq-btn gq-next';nx.textContent=k<N-1?'Next question':'See your score';nx.onclick=next;det.parentNode.appendChild(nx);nx.focus({preventScroll:true});
 }})});
function show(){qs.forEach(function(q,k){q.hidden=k!==i});prog.textContent='Question '+(i+1)+' of '+N+' · Score '+score;var h=qs[i].querySelector('legend');if(i>0){h.setAttribute('tabindex','-1');h.focus();if(!RM)qs[i].scrollIntoView({block:'start'})}}
function next(){if(i<N-1){i++;show();return}
 qs.forEach(function(q){q.hidden=true});prog.textContent='';var b=S.best[id]||0,nb=score>b;if(nb){S.best[id]=score;save()}
 var p=score/N,msg=p===1?'Perfect round! Every answer right.':p>=.8?'Great score, well played.':p>=.5?'Good effort. Have another go to beat it.':'Every round is practice. Try again!';
 end.innerHTML='<h2>You scored '+score+' out of '+N+'</h2><p>'+msg+'</p><p class="gq-meta">'+(nb?'New best score on this device!':'Your best on this device: '+Math.max(b,score)+' out of '+N)+'</p><p><button type="button" class="gq-btn" id="gq-again">Play again</button></p>';
 end.hidden=false;end.querySelector('h2').setAttribute('tabindex','-1');end.querySelector('h2').focus();d.getElementById('gq-again').onclick=function(){location.reload()};beep(p>=.8?1046:520,.25)}
show();if(!S.seen)openHow();
})();
