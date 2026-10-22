---
name: SafeLab Sentinel
colors:
  surface: '#f7f9fb'
  surface-dim: '#d8dadc'
  surface-bright: '#f7f9fb'
  surface-container-lowest: '#ffffff'
  surface-container-low: '#f2f4f6'
  surface-container: '#eceef0'
  surface-container-high: '#e6e8ea'
  surface-container-highest: '#e0e3e5'
  on-surface: '#191c1e'
  on-surface-variant: '#45464d'
  inverse-surface: '#2d3133'
  inverse-on-surface: '#eff1f3'
  outline: '#76777d'
  outline-variant: '#c6c6cd'
  surface-tint: '#565e74'
  primary: '#000000'
  on-primary: '#ffffff'
  primary-container: '#131b2e'
  on-primary-container: '#7c839b'
  inverse-primary: '#bec6e0'
  secondary: '#0051d5'
  on-secondary: '#ffffff'
  secondary-container: '#316bf3'
  on-secondary-container: '#fefcff'
  tertiary: '#000000'
  on-tertiary: '#ffffff'
  tertiary-container: '#00201d'
  on-tertiary-container: '#0c9488'
  error: '#ba1a1a'
  on-error: '#ffffff'
  error-container: '#ffdad6'
  on-error-container: '#93000a'
  primary-fixed: '#dae2fd'
  primary-fixed-dim: '#bec6e0'
  on-primary-fixed: '#131b2e'
  on-primary-fixed-variant: '#3f465c'
  secondary-fixed: '#dbe1ff'
  secondary-fixed-dim: '#b4c5ff'
  on-secondary-fixed: '#00174b'
  on-secondary-fixed-variant: '#003ea8'
  tertiary-fixed: '#89f5e7'
  tertiary-fixed-dim: '#6bd8cb'
  on-tertiary-fixed: '#00201d'
  on-tertiary-fixed-variant: '#005049'
  background: '#f7f9fb'
  on-background: '#191c1e'
  surface-variant: '#e0e3e5'
  danger-critical: '#DC2626'
  warning-amber: '#D97706'
  success-emerald: '#059669'
  surface-border: '#E2E8F0'
  text-main: '#1E293B'
  text-muted: '#64748B'
typography:
  display-lg:
    fontFamily: Inter
    fontSize: 36px
    fontWeight: '700'
    lineHeight: 44px
    letterSpacing: -0.02em
  headline-sm:
    fontFamily: Inter
    fontSize: 24px
    fontWeight: '600'
    lineHeight: 32px
  title-md:
    fontFamily: Inter
    fontSize: 18px
    fontWeight: '600'
    lineHeight: 24px
  body-md:
    fontFamily: Inter
    fontSize: 16px
    fontWeight: '400'
    lineHeight: 24px
  body-sm:
    fontFamily: Inter
    fontSize: 14px
    fontWeight: '400'
    lineHeight: 20px
  label-caps:
    fontFamily: Inter
    fontSize: 12px
    fontWeight: '700'
    lineHeight: 16px
    letterSpacing: 0.05em
  mono-data:
    fontFamily: Inter
    fontSize: 14px
    fontWeight: '500'
    lineHeight: 20px
    letterSpacing: -0.01em
rounded:
  sm: 0.125rem
  DEFAULT: 0.25rem
  md: 0.375rem
  lg: 0.5rem
  xl: 0.75rem
  full: 9999px
spacing:
  sidebar-width: 260px
  utility-bar-height: 64px
  gutter: 24px
  container-padding: 32px
  stack-sm: 8px
  stack-md: 16px
  stack-lg: 24px
---

## Brand & Style

The design system is engineered for **SafeLab Sentinel**, an enterprise-grade safety operations console. The brand personality is rooted in **reliability, precision, and authority**. It serves a dual purpose: providing high-level situational awareness for administrators and rapid response capabilities for duty personnel.

The design style is **Corporate / Modern** with a strong emphasis on functional density and information hierarchy. It borrows the clarity of traditional enterprise software but utilizes modern spacing and subtle elevation to reduce cognitive load during high-stress safety incidents. The interface remains "quiet" during normal operations but becomes highly expressive and high-contrast when critical safety thresholds are breached.

**Key visual principles:**
- **Desktop-First Efficiency:** Prioritizing data density for large monitors while maintaining clear tap targets for potential tablet use.
- **Systematic Order:** A strict adherence to grid systems to convey a sense of stability and institutional trust.
- **Safety-First Semantics:** Color is never decorative; it is reserved for status communication and directional guidance.

## Colors

The palette is anchored by a deep professional navy (`primary`) and a functional blue (`secondary`) to establish a trustworthy, enterprise environment. The background is a very light "cool" gray to reduce eye strain during long shifts.

**Functional Color Application:**
- **Primary/Neutral:** Used for structural elements like the sidebar, headers, and navigation.
- **Teal/Green:** Reserved for "System Healthy" or "Node Active" states.
- **Amber:** Used for non-critical warnings or sensor nodes nearing threshold limits.
- **Red:** Strictly reserved for active fire, smoke detection, or critical hardware failure.
- **Blue (Secondary):** Used for primary actions, links, and active selection states.

## Typography

This design system uses **Inter** for all applications. It is chosen for its exceptional legibility in data-heavy environments and its neutral, systematic tone. 

**Typographic Rules:**
- **Headlines:** Use tight letter spacing for large displays to maintain a modern, "tucked" look.
- **Labels:** Use `label-caps` for table headers and section dividers to distinguish metadata from content.
- **Data Display:** For sensor readings and numerical logs, use the medium weight to ensure high contrast against the light background.
- **Hierarchy:** Maintain clear vertical rhythm by using the 8px baseline grid for line heights.

## Layout & Spacing

The layout follows a **Fixed Grid** model optimized for desktop viewing. 

**Structural Components:**
- **Sidebar:** Fixed at `260px`. It houses the primary navigation and the branding.
- **Utility Bar:** Fixed at the top (`64px`), containing global search, notification alerts, and user profile access.
- **Central Content:** A fluid area between the sidebar and the right edge, but content within is capped at a maximum width of `1440px` to maintain line-length readability.
- **Responsive Behavior:** 
    - **Desktop (>1024px):** Full 12-column grid.
    - **Tablet (768px - 1024px):** Sidebar collapses into a narrow icon-only bar (`72px`).
    - **Mobile (<768px):** Navigation moves to a hamburger menu or bottom bar (transitioning to the mobile-specific app design).

## Elevation & Depth

To maintain a "serious" enterprise feel, the system uses **Tonal Layers** and **Low-Contrast Outlines** rather than heavy shadows.

- **Level 0 (Background):** The base `#F8FAFC` surface.
- **Level 1 (Cards/Sidebar):** White surfaces with a `1px` border of `#E2E8F0`. This is the standard for KPI cards and data tables.
- **Level 2 (Active Elements):** For hovered states or active cards, a very soft, diffused shadow (10% opacity) is used to suggest interactivity.
- **Level 3 (Modals/Drawers):** These use a clean white surface with a medium-diffused shadow and a 40% dark overlay on the content below to focus attention.

**Depth Metaphor:** Elements that are higher in the "Z-axis" are physically closer to the user's attention (e.g., an Emergency Alert drawer slides *over* the dashboard).

## Shapes

The design system utilizes **Soft** roundedness (`0.25rem`). This strikes a balance between the clinical sharpness of industrial software and the approachability of modern SaaS.

- **Buttons & Inputs:** `4px` (0.25rem) radius.
- **Cards & Drawers:** `8px` (0.5rem) radius for a slightly softer feel on larger containers.
- **Status Chips:** Full pill-shape (`rounded-full`) to distinguish them from interactive buttons.

## Components

### Data Tables
Tables are the backbone of the system. Use high-density rows (40px height) with light horizontal dividers. Column headers use `label-caps` and are sticky during vertical scrolling.

### KPI Cards
Standardized containers for "Total Assets," "Active Alerts," and "Sensor Status." They must include a clear title, a primary value (bold), and a status-colored indicator (e.g., a green dot for "Healthy").

### Status Chips
Compact badges with light-tinted backgrounds and dark-text (e.g., Emergency = Light Red Background + Dark Red Text). 

### Side Drawers
Used for "Asset Detail" or "Alert Investigation." They slide from the right, occupying 30% of the screen width, allowing the user to view the list and the detail simultaneously.

### Input Fields
Strict, rectangular fields with `1px` borders. The border color changes to `secondary_color_hex` on focus. Error states use `danger-critical` for borders and helper text.

### Confirmation Modals
Centered, minimal, and serious. "Destructive" actions (like deleting a sensor node) must use a red primary button and require an explicit confirmation step.