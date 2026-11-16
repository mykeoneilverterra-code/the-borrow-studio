// The Borrow Studio — mobile navigation and dress slideshow.
const menuButton = document.getElementById('nav-toggle');
const menu = document.getElementById('nav-links');

if (menuButton && menu) {
  menuButton.addEventListener('click', () => {
    const opened = menu.classList.toggle('is-open');
    menuButton.setAttribute('aria-expanded', String(opened));
  });
  menu.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => {
    menu.classList.remove('is-open');
    menuButton.setAttribute('aria-expanded', 'false');
  }));
}

const slider = document.querySelector('[data-dress-slider]');
if (slider) {
  const slides = Array.from(slider.querySelectorAll('[data-slide-index]'));
  const title = slider.querySelector('[data-slide-title]');
  const currentText = slider.querySelector('[data-slide-current]');
  const previous = slider.querySelector('[data-slide-prev]');
  const next = slider.querySelector('[data-slide-next]');
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  let current = 0;
  let timer = null;

  function showSlide(index) {
    if (slides.length === 0) return;
    current = (index + slides.length) % slides.length;
    slides.forEach((slide, i) => {
      const active = i === current;
      slide.classList.toggle('is-active', active);
      slide.setAttribute('aria-hidden', String(!active));
    });
    const image = slides[current].querySelector('img');
    if (title && image) title.textContent = image.alt.split(' — ')[0];
    if (currentText) currentText.textContent = String(current + 1).padStart(2, '0');
  }

  function stopAutoPlay() {
    if (timer !== null) window.clearInterval(timer);
    timer = null;
  }

  function startAutoPlay() {
    if (reducedMotion || slides.length < 2 || document.hidden || timer !== null) return;
    timer = window.setInterval(() => showSlide(current + 1), 4800);
  }

  function advance(amount) {
    showSlide(current + amount);
    stopAutoPlay();
    startAutoPlay();
  }

  previous?.addEventListener('click', () => advance(-1));
  next?.addEventListener('click', () => advance(1));
  slider.addEventListener('mouseenter', stopAutoPlay);
  slider.addEventListener('mouseleave', startAutoPlay);
  slider.addEventListener('focusin', stopAutoPlay);
  slider.addEventListener('focusout', (event) => {
    if (!slider.contains(event.relatedTarget)) startAutoPlay();
  });
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) stopAutoPlay();
    else startAutoPlay();
  });

  showSlide(0);
  startAutoPlay();
}
