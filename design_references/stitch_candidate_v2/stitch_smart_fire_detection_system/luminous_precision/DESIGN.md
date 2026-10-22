---
name: Luminous Precision
colors:
  surface: '#faf9fe'
  surface-dim: '#dad9df'
  surface-bright: '#faf9fe'
  surface-container-lowest: '#ffffff'
  surface-container-low: '#f4f3f8'
  surface-container: '#eeedf3'
  surface-container-high: '#e9e7ed'
  surface-container-highest: '#e3e2e7'
  on-surface: '#1a1b1f'
  on-surface-variant: '#414755'
  inverse-surface: '#2f3034'
  inverse-on-surface: '#f1f0f5'
  outline: '#717786'
  outline-variant: '#c1c6d7'
  surface-tint: '#005bc1'
  primary: '#0058bc'
  on-primary: '#ffffff'
  primary-container: '#0070eb'
  on-primary-container: '#fefcff'
  inverse-primary: '#adc6ff'
  secondary: '#4c4aca'
  on-secondary: '#ffffff'
  secondary-container: '#6664e4'
  on-secondary-container: '#fffbff'
  tertiary: '#ba0034'
  on-tertiary: '#ffffff'
  tertiary-container: '#e51245'
  on-tertiary-container: '#fffbff'
  error: '#ba1a1a'
  on-error: '#ffffff'
  error-container: '#ffdad6'
  on-error-container: '#93000a'
  primary-fixed: '#d8e2ff'
  primary-fixed-dim: '#adc6ff'
  on-primary-fixed: '#001a41'
  on-primary-fixed-variant: '#004493'
  secondary-fixed: '#e2dfff'
  secondary-fixed-dim: '#c2c1ff'
  on-secondary-fixed: '#0c006a'
  on-secondary-fixed-variant: '#3631b4'
  tertiary-fixed: '#ffdada'
  tertiary-fixed-dim: '#ffb3b5'
  on-tertiary-fixed: '#40000c'
  on-tertiary-fixed-variant: '#920027'
  background: '#faf9fe'
  on-background: '#1a1b1f'
  surface-variant: '#e3e2e7'
typography:
  display-lg:
    fontFamily: Inter
    fontSize: 48px
    fontWeight: '700'
    lineHeight: 56px
    letterSpacing: -0.022em
  display-lg-mobile:
    fontFamily: Inter
    fontSize: 34px
    fontWeight: '700'
    lineHeight: 41px
    letterSpacing: -0.011em
  headline-lg:
    fontFamily: Inter
    fontSize: 32px
    fontWeight: '600'
    lineHeight: 40px
    letterSpacing: -0.015em
  headline-md:
    fontFamily: Inter
    fontSize: 24px
    fontWeight: '600'
    lineHeight: 30px
    letterSpacing: -0.01em
  body-lg:
    fontFamily: Inter
    fontSize: 17px
    fontWeight: '400'
    lineHeight: 24px
    letterSpacing: -0.01em
  body-md:
    fontFamily: Inter
    fontSize: 15px
    fontWeight: '400'
    lineHeight: 21px
    letterSpacing: -0.005em
  label-md:
    fontFamily: Inter
    fontSize: 13px
    fontWeight: '500'
    lineHeight: 18px
    letterSpacing: 0.01em
  label-sm:
    fontFamily: Inter
    fontSize: 11px
    fontWeight: '600'
    lineHeight: 13px
    letterSpacing: 0.03em
rounded:
  sm: 0.25rem
  DEFAULT: 0.5rem
  md: 0.75rem
  lg: 1rem
  xl: 1.5rem
  full: 9999px
spacing:
  unit: 8px
  container-max-width: 1200px
  gutter: 24px
  margin-desktop: 64px
  margin-mobile: 20px
  section-gap: 80px
---

## Brand & Style

The design system is centered on a "breathable luxury tech" aesthetic, prioritizing clarity, intentionality, and high-end craftsmanship. It targets a discerning audience that values efficiency wrapped in a premium, calm interface. 

The style is a sophisticated blend of **Modern Minimalism** and **Glassmorphism**. It leverages expansive white space to reduce cognitive load and high-fidelity depth to create a sense of physical presence. The emotional response is one of "effortless power"—a professional tool that feels as intuitive and refined as consumer hardware. Key visual signatures include large-scale typography, translucent materials, and precision-engineered spacing.

## Colors

The palette is rooted in a crisp, high-key light mode. The foundation is a pure white (`#FFFFFF`) for primary surfaces to ensure maximum "pop" for content, while the global canvas uses an extremely subtle off-white (`#FBFBFB`) to provide soft contrast for card elements.

Accent colors are derived from classic system palettes but applied with restraint. **System Blue** is the primary driver for interaction and focus, while **System Red** is reserved for destructive actions or high-priority alerts. Neutral tones are used sparingly for secondary labels and borders to maintain a vibrant, clean atmosphere.

## Typography

This design system utilizes **Inter** for its systematic, utilitarian clarity and exceptional legibility at all scales. The typographic hierarchy is characterized by significant contrast between bold, tight-tracked display headers and airy, readable body text.

Tracking (letter-spacing) is vital: larger headers use negative tracking to appear more cohesive and "designed," while smaller labels use slightly increased tracking to ensure legibility. Leading is generous to support the breathable layout philosophy. Use "Label-SM" for metadata or secondary categories, always set in medium or semi-bold weights to maintain hierarchy despite the small size.

## Layout & Spacing

The layout philosophy follows a **fixed-center grid** for marketing or landing pages and a **fluid dashboard model** for application views. A strict 8px base unit governs all dimensions. 

Whitespace is treated as a core design element rather than "empty space." Vertical gaps between sections are intentionally large (80px+) to allow the user's eye to rest. For dashboard layouts, the sidebar is fixed at 280px, while the main content area utilizes a fluid grid with generous internal padding (32px to 48px). Mobile layouts transition to a single column with reduced margins but maintain the 8px rhythmic spacing for vertical consistency.

## Elevation & Depth

Hierarchy is established through **Glassmorphism** and **Ambient Shadows** rather than heavy lines or color blocks.

1.  **The Sidebar & Modals:** Use a high-quality backdrop-blur (20px to 30px) with a semi-transparent white fill (e.g., `rgba(255, 255, 255, 0.7)`). Apply a 0.5px solid white border to simulate light hitting the edge of the glass.
2.  **Cards:** Elements are typically borderless, sitting on the #FBFBFB background. Depth is created using a "Large Ambient Shadow": a multi-layered shadow with a very low opacity (4-8%) and a wide blur radius (30px-50px) to make the card feel like it is floating softly above the surface.
3.  **Active States:** Buttons and interactive cards should use a subtle inner-glow or a slightly more defined shadow on hover to simulate physical depression or lift.

## Shapes

The design system employs a "Hyper-Rounded" aesthetic. Standard components like buttons and input fields use a **0.5rem (8px)** radius, while larger structural elements like cards and modals utilize **1rem (16px)** to **1.5rem (24px)**. 

Avoid sharp corners entirely. All selections and hover states should use rounded rectangles (squiggles/super-ellipses) to maintain the organic, friendly tech feel. Iconography should follow suit, using rounded terminals and thin-to-medium strokes.

## Components

### Buttons
Primary buttons use the System Blue background with white text and a soft, localized shadow that matches the button color (tinted shadow). Secondary buttons are ghost-style with a subtle gray background on hover.

### Sidebar
The navigation sidebar is a translucent glass pane. Navigation items use thin-stroke icons. The "Active" state is indicated by a soft, semi-transparent blue pill-shaped background behind the icon and text, rather than a heavy side-border.

### Input Fields
Inputs are minimalist: a light gray background (`#F2F2F7`) that transitions to white with a 2px System Blue focus ring. Labels are placed above the field in "Label-MD" typography.

### Cards
Cards are pure white with large corner radii (16px). They should be entirely borderless. Use the "Large Ambient Shadow" defined in the Elevation section to separate them from the light gray background.

### Chips & Tags
Use a "Pill" shape (fully rounded). Backgrounds should be low-saturation versions of the accent colors (e.g., light sky blue background with dark blue text) to keep them legible but unobtrusive.