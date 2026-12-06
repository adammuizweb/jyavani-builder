# Jy Builder

Visual drag-and-drop builder for [Jyavani CMS](https://github.com/adammuizweb/jyavani). Works with articles, pages, and themes.

![Version](https://img.shields.io/badge/version-3.5.0-blue)
![PHP](https://img.shields.io/badge/PHP-%3E%3D8.1-purple)
![License](https://img.shields.io/badge/license-MIT-green)

## Features

- **WYSIWYG iframe canvas** with inline text editing
- **Public-shell preview** with the active theme header and footer shown muted and noninteractive
- **Section > Row > Column > Element** hierarchy (Divi-style)
- **Active/inactive node status** - retain draft structure while omitting inactive branches from public HTML and CSS
- **24 element types**: heading, richtext, image, button, icon, spacer, divider, video, accordion, profile quote, tabs, counter, countdown, gallery, carousel, card, testimonial, pricing, iconbox, published preset, posts grid, form, HTML, shortcode
- **Drag-and-drop** palette with pointer-based cross-iframe DnD
- **Responsive controls** — per-device settings for desktop, tablet, mobile
- **Design tokens** — 8 color tokens, typography scale, spacing system
- **Dual icon libraries** — Core Lucide plus 324 bundled Heroicons Outline icons with editable color
- **Draft/publish workflow** — edits never touch live until published
- **Revisions** — automatic snapshots on each publish (cap 20)
- **Template library** — save sections as reusable templates
- **Entrance animations** — fade, slide, zoom, flip
- **Shape dividers** — wave, tilt, curve, triangle, zigzag SVG
- **Section backgrounds** — color, gradient, image with overlay
- **Edge-to-edge layouts** — stretch sections with zero padding
- **HTML import** — auto-converts existing post content to builder layout
- **AI generation** — paste `ai.md` into any AI chat to generate layouts
- **Role-based access** — author/editor own posts only, admin all
- **Mobile-friendly builder** — slide-over panels, tap-to-insert
- **Theme Content integration** — open assigned homepage content directly in Builder, with optional localized homepage mappings
- **Accessible interactive content** — keyboard tabs, content sliders, and responsive card rails
- **Zero dependencies** — no build tools, no npm, pure PHP + vanilla JS

## Installation

1. Download the latest release zip
2. Upload via **Dashboard → Plugins → Upload Plugin**
3. Activate — the "Jy Builder" menu appears under Pages

Manual extraction is not supported. Install through the Plugin Manager so Core
can run database migrations and publish the declared static assets before the
plugin becomes active.

## Usage

### Creating a page

1. Go to **Jy Builder** in the sidebar
2. Click **New** or select an existing post
3. Drag sections and elements from the left panel
4. Edit text inline, adjust settings in the right panel
5. Click **Publish** when ready

### AI-assisted landing pages

1. Copy the contents of [`ai.md`](ai.md)
2. Paste into any AI chat (ChatGPT, Claude, Gemini)
3. Describe your landing page: *"Create a landing page for a SaaS product"*
4. Import the generated JSON into the builder
5. Fine-tune visually

### Element types

| Group | Elements |
|-------|----------|
| Basic | Heading, Rich Text, Image, Button, Icon, Spacer, Divider, Video |
| Content | Accordion, Profile Quote, Tabs, Counter, Countdown, Gallery, Carousel, Card, Testimonial, Pricing, Icon Box |
| Dynamic | Published Preset, Posts Grid, Form |
| Advanced | HTML, Shortcode |

### Section layouts

| Layout | Behavior |
|--------|----------|
| **Boxed** | Content constrained to theme container (1200px default) |
| **Full** | Background bleeds to viewport, content constrained |
| **Stretch** | Everything edge-to-edge |

Set Content Padding to 0 for true edge-to-edge sections.

### Keyboard shortcuts

| Shortcut | Action |
|----------|--------|
| `Ctrl+Z` | Undo |
| `Ctrl+Y` | Redo |
| `Ctrl+B` | Toggle elements panel |

## Architecture

```
Section (full-width horizontal band)
  └─ Row (horizontal flex container)
       └─ Column (vertical container, width %)
            └─ Element (content block)
```

- **Storage**: `jvb_layouts` table (draft/published JSON per post)
- **Revisions**: `jvb_revisions` table (snapshots on publish)
- **Templates**: `jvb_templates` table (section/page library)
- **Localized homepages**: optional `jvb_home_locales` mappings for published Theme Content layouts
- **Design tokens**: stored in CMS settings (`jvb_design_tokens`)
- **Frontend**: `post_content` filter renders published layout
- **Fallback**: rendered HTML synced to `posts.content` on publish

Trusted integrations can register an isolated localized Theme Content layout with
`jvb_set_home_locale_target($pdo, $sourcePostId, $locale, $localizedPostId)` and
remove it with `jvb_remove_home_locale_target()`. Both posts must be Theme Content
with Builder layouts; only published posts and layouts become public routes.

## Requirements

- Jyavani CMS ≥ 2.3.160
- PHP ≥ 8.1
- PDO, JSON extensions

## Author

[Adam Muiz](https://jyavani.com/member/adammuiz/)

## License

MIT

Bundled Heroicons Outline assets are licensed under the MIT License, Copyright
Tailwind Labs, Inc. See `assets/icon-packs/HEROICONS-LICENSE.txt`.
