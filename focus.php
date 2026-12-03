<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/growth_model.php';
$user = require_login();
$active = 'focus';
$pageTitle = 'Focus Room';
$pageSubtitle = 'Protect one block of time for the work that matters.';
$tasks = fetch_personal_tasks((int)$user['id'], false);
$stats = focus_stats((int)$user['id']);
$selectedTask = (int)($_GET['task'] ?? 0);
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Focus Room - StudyBuddy</title><link rel="stylesheet" href="assets/css/tailwind.css?v=20261203a"><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/css/style.css?v=20261203b"></head>
<body class="bg-[var(--paper)]"><div class="flex"><?php include 'includes/sidebar.php'; ?><main class="flex-1 px-8 py-8 max-w-[1400px]"><?php include 'includes/topbar.php'; ?>
  <div class="focus-layout">
    <section class="focus-stage card">
      <div class="focus-stage-top"><span class="eyebrow">DISTRACTION-FREE MODE</span><div id="focus-state" class="focus-state"><i></i><span>Ready</span></div></div>
      <div class="focus-mode-switch" role="group" aria-label="Timer length"><button type="button" data-focus-minutes="25" class="active">25 min focus</button><button type="button" data-focus-minutes="50">50 min deep work</button><button type="button" data-focus-minutes="5">5 min break</button></div>
      <div class="focus-clock-wrap"><svg class="focus-ring" viewBox="0 0 240 240" aria-hidden="true"><circle class="focus-ring-track" cx="120" cy="120" r="105"></circle><circle id="focus-ring-progress" class="focus-ring-progress" cx="120" cy="120" r="105"></circle></svg><div class="focus-clock"><strong id="focus-time">25:00</strong><span id="focus-caption">Ready when you are</span></div></div>
      <label class="focus-task-select"><span>What are you focusing on?</span><select id="focus-task"><option value="">General study time</option><?php foreach($tasks as $task): ?><option value="<?= (int)$task['id'] ?>" <?= $selectedTask===(int)$task['id']?'selected':'' ?>><?= e($task['title']) ?><?= $task['subject']?' · '.e($task['subject']):'' ?></option><?php endforeach; ?></select></label>
      <div class="focus-actions"><button type="button" id="focus-toggle" class="btn-primary">Start Focus</button><button type="button" id="focus-reset" class="btn-ghost bg-white">Reset</button></div>
      <p id="focus-message" class="focus-message">Your timer keeps its place if you leave and come back.</p>
    </section>

    <aside class="focus-insights">
      <section class="card p-6"><span class="eyebrow">YOUR MOMENTUM</span><div class="focus-stat-grid"><div><strong id="today-minutes"><?= $stats['today_minutes'] ?></strong><span>minutes today</span></div><div><strong><?= $stats['week_minutes'] ?></strong><span>minutes this week</span></div><div><strong><?= $stats['sessions'] ?></strong><span>focus blocks</span></div><div><strong><?= $stats['streak'] ?></strong><span>day streak</span></div></div></section>
      <section class="card p-6 focus-tips"><span class="eyebrow">FOCUS RITUAL</span><ol><li><b>1</b><span>Choose one clear task—not a whole subject.</span></li><li><b>2</b><span>Silence notifications and close unused tabs.</span></li><li><b>3</b><span>When the timer ends, write the next action.</span></li></ol><a href="planner.php" class="btn-dark block text-center mt-5">Open Study Planner</a></section>
    </aside>
  </div>
<script>
(()=>{
const time=document.getElementById('focus-time'),caption=document.getElementById('focus-caption'),toggle=document.getElementById('focus-toggle'),reset=document.getElementById('focus-reset'),ring=document.getElementById('focus-ring-progress'),task=document.getElementById('focus-task'),message=document.getElementById('focus-message'),state=document.getElementById('focus-state'),today=document.getElementById('today-minutes'),buttons=[...document.querySelectorAll('[data-focus-minutes]')];
const storageKey='studybuddy-focus-v1-<?= (int)$user['id'] ?>',circumference=2*Math.PI*105;let timer=null,minutes=25,total=1500,remaining=1500,running=false,endAt=0;
ring.style.strokeDasharray=String(circumference);
const format=value=>`${String(Math.floor(value/60)).padStart(2,'0')}:${String(value%60).padStart(2,'0')}`;
const draw=()=>{time.textContent=format(Math.max(0,remaining));ring.style.strokeDashoffset=String(circumference*(1-Math.max(0,remaining)/total));caption.textContent=running?'Stay with one task':'Ready when you are';toggle.textContent=running?'Pause Focus':remaining<total?'Resume Focus':'Start Focus';state.classList.toggle('active',running);state.querySelector('span').textContent=running?'Focusing':'Ready';document.title=running?`${format(remaining)} · Focus Room`:'Focus Room - StudyBuddy'};
const persist=()=>localStorage.setItem(storageKey,JSON.stringify({minutes,total,remaining,running,endAt,taskId:task.value}));
const stopTick=()=>{clearInterval(timer);timer=null};
const complete=async()=>{stopTick();running=false;remaining=0;draw();localStorage.removeItem(storageKey);message.textContent='Focus block complete — great work.';try{const data=new FormData();data.append('csrf_token',<?= json_encode(csrf_token()) ?>);data.append('minutes',String(minutes));data.append('task_id',task.value);const response=await fetch('focus_api.php',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:data});const result=await response.json();if(result.ok&&today)today.textContent=result.stats.today_minutes}catch(_){message.textContent='Block complete. Your time could not be saved.'}}
const tick=()=>{if(!running)return;remaining=Math.max(0,Math.ceil((endAt-Date.now())/1000));draw();persist();if(remaining<=0)complete()};
const startTick=()=>{stopTick();timer=setInterval(tick,250);tick()};
toggle.addEventListener('click',()=>{if(running){remaining=Math.max(0,Math.ceil((endAt-Date.now())/1000));running=false;stopTick()}else{if(remaining<=0)remaining=total;running=true;endAt=Date.now()+remaining*1000;startTick()}persist();draw()});
reset.addEventListener('click',()=>{running=false;stopTick();remaining=total;localStorage.removeItem(storageKey);message.textContent='Timer reset. Choose one task and begin again.';draw()});
buttons.forEach(button=>button.addEventListener('click',()=>{if(running)return;minutes=Number(button.dataset.focusMinutes);total=minutes*60;remaining=total;buttons.forEach(item=>item.classList.toggle('active',item===button));message.textContent=minutes===5?'Take a real break: stand up, breathe, and reset.':'Your timer keeps its place if you leave and come back.';persist();draw()}));
task.addEventListener('change',persist);
try{const saved=JSON.parse(localStorage.getItem(storageKey)||'null');if(saved&&saved.total){minutes=Number(saved.minutes)||25;total=Number(saved.total);remaining=Number(saved.remaining);running=!!saved.running;endAt=Number(saved.endAt)||0;if(saved.taskId)task.value=String(saved.taskId);buttons.forEach(button=>button.classList.toggle('active',Number(button.dataset.focusMinutes)===minutes));if(running){remaining=Math.max(0,Math.ceil((endAt-Date.now())/1000));if(remaining<=0)complete();else startTick()}}}catch(_){localStorage.removeItem(storageKey)}
draw();window.addEventListener('studybuddy:before-swap',()=>{stopTick();persist()},{once:true});
})();
</script></main></div></body></html>
