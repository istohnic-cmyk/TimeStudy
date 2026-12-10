'use strict';
const timer = document.getElementById('timer');
if (timer) {
 const deadline = Date.now() + Math.max(0, Number(timer.dataset.seconds)) * 1000;
 const render = () => {
  const remain = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
  const min = Math.floor(remain / 60);
  const sec = remain % 60;
  timer.textContent = `${String(min).padStart(2, '0')}:${String(sec).padStart(2, '0')}`;
  if (!remain) timer.textContent = '00:00 — сохраните интервал';
  return remain;
 };
 if (render()) {
  const id = setInterval(() => {if (!render()) clearInterval(id);}, 250);
 }
}
document.querySelectorAll('form.inline').forEach(form => {
 const action = form.querySelector('input[name="action"]');
 if (action && action.value.endsWith('_delete')) {
  form.addEventListener('submit', event => {
   if (!window.confirm('Удалить запись?')) event.preventDefault();
  });
 }
});

// Keep the content reachable on narrow displays without scrolling past all tools.
const menu = document.querySelector('.sidebar-menu');
if (menu && window.matchMedia('(max-width: 800px)').matches) {
 menu.open = false;
}
