(() => {
    const gallery = document.querySelector('.detail-photos');
    const viewer = document.querySelector('.photo-viewer');
    if (!viewer?.showModal) return;
    const slides = [...gallery.querySelectorAll('.photo-open')];
    const expanded = viewer.querySelector('img');
    const carousel = slides.length >= 3;
    const wide = matchMedia('(min-width: 760px)');
    wide.addEventListener('change', () => show(current));
    let current = 0;
    function show(index) {
        current = (index + slides.length) % slides.length;
        if (carousel) slides.forEach((slide, i) => {
            const offset = (i - current + slides.length) % slides.length;
            slide.hidden = offset >= (wide.matches ? 3 : 1);
            slide.style.order = offset;
        });
        const image = slides[current].querySelector('img');
        expanded.src = image.src;
        expanded.alt = image.alt;
        for (const counter of document.querySelectorAll('.photo-count')) {
            counter.textContent = (current + 1) + ' / ' + slides.length;
        }
    }
    slides.forEach((slide, i) => slide.addEventListener('click', event => {
        event.preventDefault();
        show(i);
        viewer.showModal();
    }));
    viewer.querySelector('.photo-close').addEventListener('click', () => viewer.close());
    viewer.addEventListener('close', () => slides[current].focus({preventScroll:true}));
    for (const area of [gallery, viewer]) {
        if (!area.querySelector('.photo-next')) continue;
        area.querySelectorAll('button, .photo-count').forEach(el => { el.hidden = false; });
        area.querySelector('.photo-prev').addEventListener('click', () => show(current - 1));
        area.querySelector('.photo-next').addEventListener('click', () => show(current + 1));
        area.addEventListener('keydown', event => {
            if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return;
            event.preventDefault();
            const onSlide = event.target.matches('.photo-open');
            show(current + (event.key === 'ArrowRight' ? 1 : -1));
            if (onSlide) slides[current].focus({preventScroll:true});
        });
    }
    show(0);
})();
