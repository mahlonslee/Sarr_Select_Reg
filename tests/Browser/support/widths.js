/**
 * The window widths the tests use, in px. The style sheet changes at 500, 700/701,
 * 767/768 and 980/981 (public/assets/css/site.css), so both sides of each change are
 * here. When a breakpoint moves, change it here too.
 */

/** Every page is opened at each of these: a phone, a phone held sideways, a tablet, a small and a full desktop. */
export const MAIN_WIDTHS = [375, 740, 820, 1024, 1280];

/** Every page is also stretched through these, looking only for things that do not fit. */
export const SWEEP_WIDTHS = [320, 360, 390, 412, 500, 501, 600, 700, 701, 767, 768, 900, 980, 981, 1100, 1440];

export const HEIGHT = 900;

/** The comparison before and after a change looks at both sides of every width where the layout changes. */
export const COMPARE_WIDTHS = [320, 375, 500, 501, 700, 701, 767, 768, 980, 981, 1280];
