# Pouch — Project Branding & Coding Agent Brief

> **Small footprint. Big commerce.**
>
> An e-commerce platform by Cedar + Code. Powered by Pooch.

## 1. Project overview

Pouch is an e-commerce software project built on the Pooch web application framework. It should provide an approachable, professional foundation for building and managing online stores without unnecessary complexity.

The name is intentionally related to Pooch: the two names look and sound similar, while a pouch suggests carrying goods, collecting money, and keeping essentials together. Pouch should have its own identity and should not appear to be software exclusively for pet stores.

| Attribute | Value |
| --- | --- |
| Product name | Pouch |
| Wordmark | `pouch.` |
| Suggested repository name | `pouch` |
| Product category | E-commerce software |
| Underlying framework | Pooch |
| Software studio | Cedar + Code |
| Primary tagline | Small footprint. Big commerce. |
| Framework attribution | Powered by Pooch |
| Studio attribution | An e-commerce platform by Cedar + Code. |

Treat Pouch as the working project name. Trademark, domain, package-name, and marketplace availability have not been verified.

## 2. Brand positioning

Pouch should communicate simplicity, ownership, reliability, and thoughtful design. The product should feel lightweight and approachable, but capable of supporting a real business.

**Brand promise:** Commerce without the complexity.

**Brand personality:**

- Friendly without being childish.
- Professional without feeling corporate.
- Minimal without feeling unfinished.
- Developer-friendly without alienating merchants.
- Confident without exaggerated marketing claims.
- Independent, practical, and thoughtfully crafted.

The canine connection to Pooch can be a subtle Easter egg, not the primary theme. Avoid paw prints, dog mascots, bones, or overt pet-store imagery as the main visual identity.

## 3. Messaging and copy

### Primary messaging

- **Product name:** Pouch
- **Primary tagline:** Small footprint. Big commerce.
- **Supporting tagline:** Commerce without the complexity.
- **Short description:** Pouch is an e-commerce platform built on Pooch, designed to make running an online store simpler.

### Alternative taglines

- Everything you need. Nothing you don't.
- Good things come in small packages.
- Own your store. Own your code.
- Unleash your storefront.
- E-commerce. Off the leash.

Use the primary tagline for the main product identity. The final two alternatives are better suited to occasional playful marketing than the default interface. Use ownership and completeness claims only once the actual product capabilities and licensing support them.

### Suggested landing page copy

**Headline:** Small footprint. Big commerce.

**Supporting text:** Meet Pouch, an e-commerce platform built on the Pooch framework. Designed to bring the essentials of online selling together in one clean, approachable experience.

**Suggested calls to action:** Explore Pouch · View documentation · Get started

Use calls to action only where corresponding destinations exist. Until the software is ready, describe it as in development rather than implying it is already available or feature-complete.

### Attribution

Use `Powered by Pooch` where framework attribution is relevant and `An e-commerce platform by Cedar + Code.` in product marketing. A suitable site footer is `Built by Cedar + Code · Powered by Pooch`. Do not invent website URLs; use verified project links or configuration placeholders.

## 4. Visual identity

### Logo concept

A minimal outline of a shopping bag with a subtle smiling face, paired with a bold lowercase `pouch.` wordmark. The period is part of the visual wordmark, but is not necessary when referring to the product in prose.

The bag represents commerce, while its friendly expression subtly complements the Pooch name. Keep the logo clean enough to work at small sizes and in a single color.

### Starter SVG — horizontal lockup

The following is an editable approximation of the original branding concept. Save as `pouch-logo.svg` or adapt to the project's existing asset conventions. For standalone image use, the color falls back to dark charcoal; inline usage can set the CSS `color` property. For a final distributable logo, consider converting wordmark text to paths so rendering is consistent across platforms.

```svg
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 340 125"
     role="img" aria-labelledby="pouch-logo-title"
     style="color: #202B26">
  <title id="pouch-logo-title">Pouch — Powered by Pooch</title>
  <g transform="translate(49 25)" fill="none" stroke="currentColor"
     stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round">
    <path d="M5 23 H47 L52 59 Q52 67 44 67 H8 Q0 67 0 59 Z"/>
    <path d="M15 23 V14 A11 11 0 0 1 37 14 V23"/>
    <path d="M20 39 Q26 46 32 39"/>
    <circle cx="16" cy="34" r="1.5" fill="currentColor" stroke="none"/>
    <circle cx="36" cy="34" r="1.5" fill="currentColor" stroke="none"/>
  </g>
  <text x="117" y="78" font-family="Inter, system-ui, sans-serif"
        font-size="51" font-weight="700" letter-spacing="-2.5"
        fill="currentColor">pouch.</text>
  <text x="170" y="110" text-anchor="middle"
        font-family="Inter, system-ui, sans-serif" font-size="10"
        letter-spacing="3" fill="currentColor" opacity=".75">POWERED BY POOCH</text>
</svg>
```

Create these logo variants from the same geometry:

- Horizontal icon and wordmark without attribution (default application logo).
- Full lockup with `POWERED BY POOCH` (marketing use).
- Standalone shopping bag icon (favicon and app icon).
- Monochrome light and dark versions.

Do not use the complete lockup as a favicon. Keep SVGs as the primary source assets, and generate PNG or ICO derivatives only where required.

## 5. Proposed design system

The five core Pouch brand colors are Harbor Blue, Charcoal, Parchment, Blue Mist, and Clay. Harbor Blue gives Pouch a distinct identity while complementing the Cedar + Code cedar green (`#285A45`) and the golden amber (`#E5A339`) used by another product in the studio family. Those two sibling brand colors are references, not Pouch palette tokens. Only the original Cedar and Sage core colors are replaced; Charcoal, Parchment, and Clay remain unchanged. Supporting UI colors are functional tokens rather than additional core brand colors. If the repository already contains an established brand system, reconcile these choices with it rather than silently replacing it.

### Color palette

| Token | Hex | Role |
| --- | --- | --- |
| Harbor Blue | `#3E607B` | Primary buttons, active navigation, brand accent and logo icon |
| Charcoal | `#202B26` | Primary text and wordmark |
| Parchment | `#F7F6F2` | Page background |
| Blue Mist | `#E4EDF3` | Selected backgrounds and subtle accents |
| Clay | `#B45336` | Limited warm accent; validate contrast before text use |

### Supporting UI colors

| Token | Hex | Role |
| --- | --- | --- |
| Deep Harbor | `#2E485F` | Hover and pressed primary states |
| White | `#FFFFFF` | Cards, forms, surfaces and text on primary buttons |
| Muted | `#52635A` | Secondary text |
| Border | `#D6DDD7` | Decorative separators and card outlines |
| Control Border | `#829187` | Visible input boundaries where needed |
| Danger | `#B42318` | Errors and destructive actions |

Use white text on Harbor Blue primary buttons and charcoal text on Blue Mist backgrounds. Pair the Harbor Blue logo icon with the charcoal wordmark; the monochrome SVG remains available for single-color applications.

### Dark mode

The admin has a dark mode, chosen by each admin under **Your account**. It keeps the brand's character: charcoal-green
surfaces in place of Parchment and white, Parchment-toned text, and a lightened Harbor Blue (Harbor Light) for
buttons, links and the logo icon, with dark text on primary buttons. Every text pairing is at least 4.5:1, and form
field borders at least 3:1. The full set is in `public/assets/css/tokens.css` under `[data-pouch-mode=dark]`.

| Token | Hex | Role |
| --- | --- | --- |
| Harbor Light | `#8DB3D1` | Primary buttons, links, active navigation and logo icon |
| Night | `#141A17` | Page background |
| Night Surface | `#1C2420` | Cards, forms and surfaces |
| Harbor Night | `#22384A` | Selected backgrounds (Blue Mist in light mode) |
| Parchment Text | `#E8EAE4` | Primary text and wordmark |
| Muted | `#A2AEA7` | Secondary text |
| Border | `#2E3833` | Separators and card outlines |
| Control Border | `#6F7D75` | Input boundaries |
| Danger | `#FF9C8F` | Errors and destructive actions (dark text on danger buttons) |

Use `#0F1D29` text on Harbor Light buttons. Sign-in, setup and merchants' storefronts don't use the admin's dark mode;
storefronts have their own light and dark colors per theme.

### CSS design tokens

```css
:root {
  --pouch-primary: #3E607B;
  --pouch-primary-hover: #2E485F;
  --pouch-text: #202B26;
  --pouch-background: #F7F6F2;
  --pouch-surface: #FFFFFF;
  --pouch-accent-soft: #E4EDF3;
  --pouch-text-muted: #52635A;
  --pouch-border: #D6DDD7;
  --pouch-control-border: #829187;
  --pouch-accent-warm: #B45336;
  --pouch-danger: #B42318;
  --pouch-radius-sm: 6px;
  --pouch-radius-md: 10px;
  --pouch-radius-lg: 16px;
  --pouch-font: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
}
```

### Typography and interface style

- Use Inter or an existing compatible sans-serif family, with system fallbacks.
- Use strong, concise headings, readable body text, and consistent spacing.
- Use an approximately 4px-based spacing system (4, 8, 12, 16, 24, 32, 48px).
- Prefer subtle borders and modest corner radii over heavy shadows or excessive decoration.
- Use consistent outline icons, clear labels, and straightforward navigation.
- Use tabular numerals for order amounts, prices, inventory counts, and other operational data.
- Design for keyboard access, visible focus, responsive layouts, and WCAG 2.2 AA contrast; test actual rendered combinations.
- Avoid excessive gradients, animations, oversized pill controls, and generic AI-dashboard styling.

### Storefront vs. administration

Pouch's visual identity should be prominent in its administration interface, documentation, and marketing. Merchant storefronts should eventually be independently brandable, rather than forcing all stores to look like Pouch or Cedar + Code. Keep platform UI tokens separate from merchant theme tokens if storefront theming is implemented.

## 6. Instructions for the coding agent

You are starting the Pouch project, an e-commerce application using the Pooch framework. Use this document as the branding source of truth, while recognizing that the functional scope and technical architecture have not yet been finalized.

### First steps

1. Inspect the repository, its README, existing agent instructions, dependencies, and the Pooch framework documentation and examples. If Pooch source is available locally, inspect its conventions before scaffolding anything.
2. Use Pooch as the underlying framework. Do not substitute Laravel, Rails, or another application framework. Do not invent framework APIs or assume features that have not been verified.
3. Establish the project's identity in its README, configuration, document titles, and application shell using the branding above.
4. Add SVG brand assets, a favicon, and centralized design tokens using the repository's existing conventions.
5. Build a minimal responsive application shell and starter landing screen. Use the primary tagline, approved-in-this-brief product naming, and appropriate navigation. Any illustrative product data must be clearly marked as sample data.
6. Document how to install, run, and test the project using the actual Pooch tooling. Run available checks and report missing framework capabilities or dependencies rather than hiding them.
7. Create a proposed implementation roadmap for review before committing to major e-commerce architectural decisions.

### Candidate product roadmap (not yet a confirmed feature specification)

- Product catalog, categories, images, variants, and pricing.
- Merchant administration and inventory management.
- Public storefront, shopping cart, and checkout.
- Payment-provider integration and order management.
- Customer accounts or guest checkout, shipping, taxes, discounts, and transactional emails.
- Storefront theming and operational reporting.

These are possible areas for future development, not claims about current functionality. Do not assume a SaaS, single-store, multi-tenant, self-hosted, or headless architecture without a separate product decision. Do not assume a specific database, payment provider, licensing model, or deployment target unless already established in the project. Never store raw payment card details; future payment work should use a suitable provider's secure payment flow.

### Initial definition of done

- [ ] Project is named Pouch consistently in user-facing surfaces.
- [ ] Project uses the actual Pooch framework and verified conventions.
- [ ] README explains the product, development status, and working setup steps.
- [ ] Logo assets and favicon exist and display correctly.
- [ ] Shared visual design tokens are implemented.
- [ ] Starter interface is responsive and keyboard accessible.
- [ ] Existing checks pass, or blockers are documented.
- [ ] Unresolved functional and architectural decisions are identified for review.

## 7. Brand summary

**Pouch** — Small footprint. Big commerce.

*An e-commerce platform by Cedar + Code. Powered by Pooch.*
