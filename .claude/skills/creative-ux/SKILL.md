---
name: creative-ux
description: Invent original visual effects, layouts, section transitions, micro-interactions, and UX improvements for any page or component of the storefront, then pass every idea through quality gates (performance, mobile and desktop fit, SEO, conversion, accessibility, stack fit) before shipping. Use when asked to make something look richer, more creative, more engaging, less flat, or to improve visual appeal or UX of a page, section, component, or the transitions between them.
---

# Creative UX

## Purpose
Produce original, tasteful, conversion-aware visual and UX improvements for any part of the site, and make sure each one is worth its cost. Creativity comes first; the gates exist so creativity never produces junk: slow pages, desktop-only gimmicks, unreadable text, or effects that hurt sales or SEO.

The brand palette is considered good. Do not redesign colors unless explicitly asked. Work with existing tokens.

## Core principles
1. **Originate, don't clone.** Take the underlying idea from anything you know (what it does for the viewer) and build it from scratch against this project's markup, CSS, and tokens. Never copy another site's code, classes, or layout.
2. **Be inventive, not generic.** The idea vocabulary below is raw material, not a menu. Combine, mutate, invent. Avoid the default "AI landing page" look (generic gradients on everything, identical cards, blanket fade-ins).
3. **Every effect must earn its place.** It should do at least one job: guide the eye, create hierarchy or rhythm, build trust, express the brand, reduce friction, or increase desire for the product. Decoration with no job gets cut.
4. **Restraint beats volume.** Prefer 2-3 well-chosen, well-executed ideas per pass over many. A page with every trick looks noisy and slow.
5. **Products and prices stay clear.** Nothing may reduce the legibility, clarity, or tap-ability of product images, prices, stock status, or purchase actions.

## Project fit (read before designing)
- Raw PHP, no build step, lean 1 GB RAM VPS (`php:8.2-apache`). Native CSS and small vanilla JS only (`assets/js/ab-client.js` and `assets/js/client/*.js`). No frameworks, no bundlers, no heavy libraries.
- Learn the existing conventions first: check `docs/DESIGN.md`, `docs/registers/client-front.json` (SSoT for views, `site_component()` partials, CSS modules, and `ABClient` behaviors), CSS `@layer` order (`reset, tokens, base, layout, components, patterns, pages, utilities` in `assets/css/client-tokens.css`), naming style, RTL handling, and project docs (`docs/ARCHITECTURE.md`, `docs/CHANGELOG.md`). Follow them.
- Use existing CSS variables from `assets/css/client-tokens.css` (the only storefront CSS allowed to define `:root` and fallback `#hex` values). Never hardcode colors, radii, shadows, durations, or z-indexes that a token already covers. Add new tokens only when needed, in `assets/css/client-tokens.css`, following existing naming.
- Reuse existing helpers and components (`views/site/components/` via `site_component()`, `ABClient` utilities, and existing `MediaService` / WebP image handling paths). Never create a parallel implementation of something that exists. Respect the Write-Gate protocol in `.agents/skills/ab-socks-client-front/SKILL.md`: do not modify shared core infrastructure or shared storefront primitives casually during a visual task; if it seems necessary, stop and report.
- The UI is Persian, RTL-first. Use logical properties, mirror directional effects correctly, and make sure Persian text (line height, joined letterforms, numerals) looks right inside any effect.
- Target modern evergreen browsers. Use modern CSS freely (`color-mix`, container queries, `:has()`, scroll-driven animations, view transitions, `@layer`, etc.). Do not write legacy-browser fallbacks. Still, if a feature is not yet in all current evergreen engines, the page must look intentional without it (design it so the effect is a bonus, not a requirement).

## Process
1. **Understand the goal.** What should the viewer feel or do on this page/section? (browse, trust, choose, buy). Name the one primary job.
2. **Audit the target.** Read the template and CSS. Note what is flat, unclear, or weak, in BOTH the mobile and desktop view. Check actual rendering if you have a browser or screenshot tool.
3. **Ideate divergently.** Come up with at least 3 genuinely different directions. Pick the best 1-3, and say briefly why the others were dropped.
4. **Design per viewport.** For each chosen idea, decide what it does on mobile and on desktop (see "Dual-viewport rule").
5. **Implement small.** Minimal markup changes, CSS in the project's existing structure, JS only if CSS can't do it. No unrelated refactors.
6. **Run the gates** (below). Fix or simplify what fails. If an idea can't pass, drop or downgrade it and say so.
7. **Report** concisely (see "Output").

## Dual-viewport rule
Many effects look great on desktop and are useless or harmful on mobile (hover states, huge parallax, wide layered compositions, tiny details, fixed backgrounds, heavy images). Evaluate every idea at minimum at ~390px wide (touch, portrait) and ~1440px wide (pointer).
- If an idea works on both, keep one implementation.
- If it works on only one, either drop it for the other viewport or design a different idea/layout/image for that viewport. Two different treatments for one section is encouraged when it serves the user better.
- Don't ship hover-dependent meaning on touch. Provide a touch equivalent (tap, scroll, visible by default).
- Don't make mobile download desktop-only assets. Use `<picture>`/`srcset`/`sizes` or media-conditional backgrounds so each viewport fetches only what it shows.
- Check tap targets (>= 44px), thumb reach, and that effects don't cover content or fight native scroll on mobile.

## Quality gates (the funnel)
Run every idea through all gates. State pass/fail briefly for anything non-trivial.

**G1. Performance**
- No regression to LCP, CLS, or INP. Reserve space for anything that loads (width/height or aspect-ratio). Never lazy-load or delay the LCP element.
- Budget per effect: ~6 KB CSS, ~2 KB JS, zero new blocking requests, zero new third-party requests.
- Animate only `transform`, `opacity`, and (where supported and cheap) `filter`. No animating layout properties. Avoid large blurred or `backdrop-filter` areas on big surfaces and avoid stacking many of them; cap and test on mobile.
- No scroll listeners that do work per frame; use CSS scroll/view timelines or `IntersectionObserver`.
- Images: right-sized for display, modern formats, `loading="lazy"` except above the fold, `decoding="async"`. Don't ship a large source image for a small slot.
- Prefer CSS/SVG-generated visuals over image files when they achieve the same look.

**G2. Legibility and accessibility**
- Text contrast >= WCAG AA over every region it can appear on (check the busiest part of any backdrop). Add a scrim or tint rather than lowering contrast.
- Respect `prefers-reduced-motion` (keep static depth, remove motion).
- Keep focus visibility, keyboard flow, and semantic order intact. Decorative elements are `aria-hidden` and non-interactive.

**G3. SEO and content integrity**
- Real text stays real text (no text baked into images, no important text hidden or injected by JS). Heading hierarchy unchanged or improved (preserve single `<h1>` per page).
- Images keep meaningful `alt`; decorative ones get empty `alt`.
- No content shifts, no hidden-until-interaction content that search engines need, no heavy JS needed to render core content.
- Don't alter canonical, robots, or structured data as a side effect of a visual change; mention if you notice a problem.

**G4. Conversion**
- Does it direct attention toward the primary action or the product, or does it compete with it? Visual weight should follow business priority.
- Does it add friction (slower load, extra taps, cluttered choices, intrusive motion)? If yes, justify or cut.
- Trust and clarity signals (shipping, returns, guarantees, prices, stock) must stay prominent and scannable.
- Prefer patterns that reduce effort: clear hierarchy, obvious CTA, predictable navigation, sensible defaults.

**G5. Visual attention and craft**
- Clear focal point per viewport; consistent spacing rhythm; limited number of competing accents.
- Motion has purpose and consistent timing/easing (reuse existing duration and easing tokens).
- It feels like this brand, and consistent with the rest of the site, not like a pasted template.

**G6. Stack and maintainability**
- Fits existing layers/tokens/components; no `!important` wars; no duplicated magic numbers; readable, commented where non-obvious.
- Safe to remove: the effect should be isolated so it can be deleted without touching unrelated code.

## Idea vocabulary (inspiration only)
- **Depth:** fixed backdrop layers with sections scrolling over them (use a fixed pseudo-element/layer, not `background-attachment: fixed`), glass or translucent surfaces, layered soft shadows, inner highlights, subtle grain, overlapping elements that straddle sections.
- **Transitions between sections:** mask-based cross-fades, tone shifts built with `color-mix()`, non-rectangular edges (`clip-path`, SVG curves, stitched/knit/scalloped edges), overlapping sections, sticky or pinned moments, view transitions between pages.
- **Scroll and motion:** scroll-driven reveals and parallax-lite, staggered entrances (short, restrained), progress indicators, count-up or draw-on-scroll for key numbers, magnetic or spring micro-interactions on primary actions.
- **Product presentation:** smarter hover/tap states, quick-look, color/variant swatches that reflect on the image, badge systems, shelf/rail layouts, editorial "collection" blocks, sticky purchase bars on mobile, social-proof moments.
- **Typography:** one expressive display moment, variable-font weight shifts, outlined or masked text, thoughtful Persian/Latin pairing.
- **Backgrounds:** layered gradients and soft blobs from tokens, tiny SVG patterns, image backdrops used sparingly.
- **UX polish:** skeletons, empty and error states with personality, clearer feedback on add-to-cart, better navigation affordances, smarter spacing and grouping, scannable information hierarchy.

## Anti-patterns
- Cloning a reference site's structure or dozens of its classes.
- Desktop-only ideas shipped without a mobile answer.
- Autoplaying heavy animation, scroll-jacking, parallax that fights native scroll.
- Glass or transparency without verifying contrast.
- Decoration behind or over product photos and prices that reduces clarity.
- Large JS bundles or third-party libraries for visual effects.
- Hardcoded colors or values that bypass tokens.
- Fixing unrelated issues in the same change (list them at the end instead).

## Verification
Run `php tools/verify.php` (and `php -l` on any modified `.php` template) to ensure layer, token, view-purity, and SEO invariants remain intact. If a browser, screenshot, or audit tool is available, check at ~390px and ~1440px, with reduced motion on and off, and review performance (e.g. Lighthouse or DevTools). If not, say exactly what you could not verify instead of claiming it passed.

## Output
Keep the final report short:
- What you added and why (the job each effect does).
- Mobile vs desktop treatment, including any viewport-specific variants.
- Files and tokens touched.
- Gate results: anything that failed, was downgraded, or could not be verified.
- Unrelated problems noticed but not changed.
