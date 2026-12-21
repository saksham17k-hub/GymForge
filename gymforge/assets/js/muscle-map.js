(() => {
  'use strict';

  const MUSCLE_LABELS = {
    chest: 'Pectoralis Major (Chest)',
    anterior_delts: 'Anterior Deltoids (Front Shoulders)',
    lateral_delts: 'Lateral Deltoids (Side Shoulders)',
    rear_delts: 'Posterior Deltoids (Rear Shoulders)',
    biceps: 'Biceps Brachii',
    triceps: 'Triceps Brachii',
    forearms: 'Forearms & Grip',
    traps: 'Upper Trapezius',
    lats: 'Latissimus Dorsi (Lats)',
    rhomboids: 'Rhomboids & Mid Back',
    lower_back: 'Erector Spinae (Lower Back)',
    abs: 'Rectus Abdominis (Abs)',
    obliques: 'Obliques',
    quadriceps: 'Quadriceps',
    adductors: 'Inner Thigh Adductors',
    glutes: 'Gluteus Maximus (Glutes)',
    hamstrings: 'Hamstrings',
    calves: 'Gastrocnemius & Soleus (Calves)',
  };

  function applyHighlight(container, primary = [], secondary = [], selected = '') {
    const pSet = new Set(primary);
    const sSet = new Set(secondary);
    container.querySelectorAll('.gf-muscle').forEach((node) => {
      const slug = node.dataset.muscle;
      node.classList.toggle('is-primary', pSet.has(slug));
      node.classList.toggle('is-secondary', !pSet.has(slug) && sSet.has(slug));
      node.classList.toggle('is-selected', Boolean(selected) && slug === selected);
    });
  }

  function initMap(container) {
    const primary = JSON.parse(container.dataset.primary || '[]');
    const secondary = JSON.parse(container.dataset.secondary || '[]');
    const interactive = container.dataset.interactive === 'true';
    const tooltip = container.querySelector('.gf-anatomy-tooltip');

    applyHighlight(container, primary, secondary);

    container.querySelectorAll('.gf-muscle').forEach((region) => {
      const slug = region.dataset.muscle;
      const label = MUSCLE_LABELS[slug] || slug;

      region.addEventListener('mouseenter', () => {
        if (!tooltip) return;
        let role = '';
        if (region.classList.contains('is-primary')) role = ' — Primary Target';
        else if (region.classList.contains('is-secondary')) role = ' — Secondary Target';
        tooltip.textContent = `${label}${role}`;
      });

      region.addEventListener('mouseleave', () => {
        if (tooltip) {
          tooltip.textContent = container.dataset.defaultCaption || 'Hover or click a muscle region to inspect.';
        }
      });

      if (interactive) {
        region.addEventListener('click', () => {
          const current = container.dataset.selected || '';
          const next = current === slug ? '' : slug;
          container.dataset.selected = next;
          applyHighlight(container, next ? [next] : [], [], next);
          container.dispatchEvent(new CustomEvent('gf:muscle-select', {
            bubbles: true,
            detail: { slug: next, label: next ? label : '' },
          }));
        });
      }
    });
  }

  window.gfHighlightMuscles = (containerId, primary = [], secondary = [], caption = '') => {
    const container = document.getElementById(containerId);
    if (!container) return;
    container.dataset.primary = JSON.stringify(primary);
    container.dataset.secondary = JSON.stringify(secondary);
    container.dataset.selected = '';
    if (caption) container.dataset.defaultCaption = caption;
    applyHighlight(container, primary, secondary);
    const tooltip = container.querySelector('.gf-anatomy-tooltip');
    if (tooltip && caption) tooltip.textContent = caption;
  };

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.gf-anatomy-wrap').forEach(initMap);
  });
})();
