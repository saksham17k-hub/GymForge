<?php
declare(strict_types=1);

$mmId          = $mmId ?? 'gfMuscleMap';
$mmPrimary     = $mmPrimary ?? [];
$mmSecondary   = $mmSecondary ?? [];
$mmInteractive = $mmInteractive ?? false;
$mmCaption     = $mmCaption ?? 'Hover over any muscle region to inspect its anatomical name.';
?>
<div class="gf-anatomy-wrap"
     id="<?= e($mmId) ?>"
     data-primary="<?= e(json_encode(array_values($mmPrimary))) ?>"
     data-secondary="<?= e(json_encode(array_values($mmSecondary))) ?>"
     data-interactive="<?= $mmInteractive ? 'true' : 'false' ?>"
     data-default-caption="<?= e($mmCaption) ?>">

  <div class="gf-anatomy-views">
    <div class="gf-anatomy-pane">
      <div class="gf-anatomy-label">Front View</div>
      <svg viewBox="0 0 220 420" class="gf-anatomy-svg" role="img" aria-label="Front human muscle anatomy diagram">
        <circle cx="110" cy="34" r="21" class="gf-body-base"/>
        <rect x="98" y="54" width="24" height="16" rx="6" class="gf-body-base"/>
        <path d="M68,72 L152,72 L146,192 L134,218 L86,218 L74,192 Z" class="gf-body-base"/>
        <path d="M68,75 L46,96 L38,162 L28,224 L42,226 L54,168 L64,118 Z" class="gf-body-base"/>
        <path d="M152,75 L174,96 L182,162 L192,224 L178,226 L166,168 L156,118 Z" class="gf-body-base"/>
        <ellipse cx="33" cy="236" rx="7" ry="11" class="gf-body-base"/>
        <ellipse cx="187" cy="236" rx="7" ry="11" class="gf-body-base"/>
        <path d="M84,216 L108,216 L104,312 L100,388 L82,388 L74,310 Z" class="gf-body-base"/>
        <path d="M112,216 L136,216 L146,310 L138,388 L120,388 L116,312 Z" class="gf-body-base"/>
        <ellipse cx="90" cy="396" rx="14" ry="8" class="gf-body-base"/>
        <ellipse cx="130" cy="396" rx="14" ry="8" class="gf-body-base"/>

        <path class="gf-muscle" data-muscle="traps" d="M84,71 L98,60 L108,71 Z"/>
        <path class="gf-muscle" data-muscle="traps" d="M136,71 L122,60 L112,71 Z"/>
        <path class="gf-muscle" data-muscle="lateral_delts" d="M64,74 C51,78 46,92 48,108 L58,103 L66,84 Z"/>
        <path class="gf-muscle" data-muscle="lateral_delts" d="M156,74 C169,78 174,92 172,108 L162,103 L154,84 Z"/>
        <path class="gf-muscle" data-muscle="anterior_delts" d="M66,76 L79,80 L76,104 L60,104 Z"/>
        <path class="gf-muscle" data-muscle="anterior_delts" d="M154,76 L141,80 L144,104 L160,104 Z"/>
        <path class="gf-muscle" data-muscle="chest" d="M80,82 L108,82 L108,118 C96,122 81,118 76,106 Z"/>
        <path class="gf-muscle" data-muscle="chest" d="M140,82 L112,82 L112,118 C124,122 139,118 144,106 Z"/>
        <ellipse class="gf-muscle" data-muscle="biceps" cx="56" cy="133" rx="9" ry="22" transform="rotate(8 56 133)"/>
        <ellipse class="gf-muscle" data-muscle="biceps" cx="164" cy="133" rx="9" ry="22" transform="rotate(-8 164 133)"/>
        <path class="gf-muscle" data-muscle="forearms" d="M44,162 L56,164 L44,218 L32,216 Z"/>
        <path class="gf-muscle" data-muscle="forearms" d="M176,162 L164,164 L176,218 L188,216 Z"/>
        <rect class="gf-muscle" data-muscle="abs" x="95" y="124" width="13" height="18" rx="4"/>
        <rect class="gf-muscle" data-muscle="abs" x="112" y="124" width="13" height="18" rx="4"/>
        <rect class="gf-muscle" data-muscle="abs" x="95" y="145" width="13" height="18" rx="4"/>
        <rect class="gf-muscle" data-muscle="abs" x="112" y="145" width="13" height="18" rx="4"/>
        <rect class="gf-muscle" data-muscle="abs" x="96" y="166" width="12" height="28" rx="5"/>
        <rect class="gf-muscle" data-muscle="abs" x="112" y="166" width="12" height="28" rx="5"/>
        <path class="gf-muscle" data-muscle="obliques" d="M77,125 L92,128 L93,188 L81,182 Z"/>
        <path class="gf-muscle" data-muscle="obliques" d="M143,125 L128,128 L127,188 L139,182 Z"/>
        <path class="gf-muscle" data-muscle="adductors" d="M101,222 L109,222 L105,284 L96,262 Z"/>
        <path class="gf-muscle" data-muscle="adductors" d="M119,222 L111,222 L115,284 L124,262 Z"/>
        <path class="gf-muscle" data-muscle="quadriceps" d="M78,218 L99,222 L101,300 C92,306 81,304 75,292 Z"/>
        <path class="gf-muscle" data-muscle="quadriceps" d="M142,218 L121,222 L119,300 C128,306 139,304 145,292 Z"/>
        <path class="gf-muscle" data-muscle="calves" d="M79,322 C87,318 96,320 98,332 L96,372 L83,372 C77,355 76,336 79,322 Z"/>
        <path class="gf-muscle" data-muscle="calves" d="M141,322 C133,318 124,320 122,332 L124,372 L137,372 C143,355 144,336 141,322 Z"/>
      </svg>
    </div>

    <div class="gf-anatomy-pane">
      <div class="gf-anatomy-label">Back View</div>
      <svg viewBox="0 0 220 420" class="gf-anatomy-svg" role="img" aria-label="Back human muscle anatomy diagram">
        <circle cx="110" cy="34" r="21" class="gf-body-base"/>
        <rect x="98" y="54" width="24" height="16" rx="6" class="gf-body-base"/>
        <path d="M68,72 L152,72 L146,192 L134,218 L86,218 L74,192 Z" class="gf-body-base"/>
        <path d="M68,75 L46,96 L38,162 L28,224 L42,226 L54,168 L64,118 Z" class="gf-body-base"/>
        <path d="M152,75 L174,96 L182,162 L192,224 L178,226 L166,168 L156,118 Z" class="gf-body-base"/>
        <ellipse cx="33" cy="236" rx="7" ry="11" class="gf-body-base"/>
        <ellipse cx="187" cy="236" rx="7" ry="11" class="gf-body-base"/>
        <path d="M84,216 L108,216 L104,312 L100,388 L82,388 L74,310 Z" class="gf-body-base"/>
        <path d="M112,216 L136,216 L146,310 L138,388 L120,388 L116,312 Z" class="gf-body-base"/>
        <ellipse cx="90" cy="396" rx="14" ry="8" class="gf-body-base"/>
        <ellipse cx="130" cy="396" rx="14" ry="8" class="gf-body-base"/>

        <path class="gf-muscle" data-muscle="traps" d="M110,60 L82,74 L110,104 L138,74 Z"/>
        <path class="gf-muscle" data-muscle="lateral_delts" d="M64,74 C51,78 46,92 48,108 L58,102 L66,84 Z"/>
        <path class="gf-muscle" data-muscle="lateral_delts" d="M156,74 C169,78 174,92 172,108 L162,102 L154,84 Z"/>
        <path class="gf-muscle" data-muscle="rear_delts" d="M66,78 L81,82 L77,108 L60,104 Z"/>
        <path class="gf-muscle" data-muscle="rear_delts" d="M154,78 L139,82 L143,108 L160,104 Z"/>
        <path class="gf-muscle" data-muscle="rhomboids" d="M84,96 L108,107 L108,140 L84,132 Z"/>
        <path class="gf-muscle" data-muscle="rhomboids" d="M136,96 L112,107 L112,140 L136,132 Z"/>
        <path class="gf-muscle" data-muscle="lats" d="M74,108 L84,114 L92,172 L78,162 Z"/>
        <path class="gf-muscle" data-muscle="lats" d="M146,108 L136,114 L128,172 L142,162 Z"/>
        <rect class="gf-muscle" data-muscle="lower_back" x="93" y="144" width="14" height="44" rx="5"/>
        <rect class="gf-muscle" data-muscle="lower_back" x="113" y="144" width="14" height="44" rx="5"/>
        <ellipse class="gf-muscle" data-muscle="triceps" cx="56" cy="134" rx="9" ry="23" transform="rotate(8 56 134)"/>
        <ellipse class="gf-muscle" data-muscle="triceps" cx="164" cy="134" rx="9" ry="23" transform="rotate(-8 164 134)"/>
        <path class="gf-muscle" data-muscle="forearms" d="M44,162 L56,164 L44,218 L32,216 Z"/>
        <path class="gf-muscle" data-muscle="forearms" d="M176,162 L164,164 L176,218 L188,216 Z"/>
        <path class="gf-muscle" data-muscle="glutes" d="M80,192 C92,188 108,190 109,212 L106,232 C92,236 78,228 76,212 Z"/>
        <path class="gf-muscle" data-muscle="glutes" d="M140,192 C128,188 112,190 111,212 L114,232 C128,236 142,228 144,212 Z"/>
        <path class="gf-muscle" data-muscle="hamstrings" d="M77,235 L104,236 L102,306 C92,312 80,308 75,296 Z"/>
        <path class="gf-muscle" data-muscle="hamstrings" d="M143,235 L116,236 L118,306 C128,312 140,308 145,296 Z"/>
        <ellipse class="gf-muscle" data-muscle="calves" cx="89" cy="346" rx="11" ry="27"/>
        <ellipse class="gf-muscle" data-muscle="calves" cx="131" cy="346" rx="11" ry="27"/>
      </svg>
    </div>
  </div>

  <div class="gf-anatomy-tooltip"><?= e($mmCaption) ?></div>

  <div class="gf-anatomy-legend">
    <span class="gf-legend-item"><i class="gf-legend-dot primary"></i> Primary Muscle</span>
    <span class="gf-legend-item"><i class="gf-legend-dot secondary"></i> Secondary Muscle</span>
    <span class="gf-legend-item"><i class="gf-legend-dot other"></i> Other Muscles</span>
  </div>
</div>
