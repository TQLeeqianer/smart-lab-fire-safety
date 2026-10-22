---
name: Luminous Precision Mobile
colors:
  surface: '#fcf8fb'
  surface-dim: '#dcd9dc'
  surface-bright: '#fcf8fb'
  surface-container-lowest: '#ffffff'
  surface-container-low: '#f6f3f5'
  surface-container: '#f0edef'
  surface-container-high: '#eae7ea'
  surface-container-highest: '#e4e2e4'
  on-surface: '#1b1b1d'
  on-surface-variant: '#414755'
  inverse-surface: '#303032'
  inverse-on-surface: '#f3f0f2'
  outline: '#717786'
  outline-variant: '#c1c6d7'
  surface-tint: '#005bc1'
  primary: '#0058bc'
  on-primary: '#ffffff'
  primary-container: '#0070eb'
  on-primary-container: '#fefcff'
  inverse-primary: '#adc6ff'
  secondary: '#5d5e63'
  on-secondary: '#ffffff'
  secondary-container: '#dfdfe4'
  on-secondary-container: '#616267'
  tertiary: '#5a5c60'
  on-tertiary: '#ffffff'
  tertiary-container: '#737479'
  on-tertiary-container: '#fdfcff'
  error: '#ba1a1a'
  on-error: '#ffffff'
  error-container: '#ffdad6'
  on-error-container: '#93000a'
  primary-fixed: '#d8e2ff'
  primary-fixed-dim: '#adc6ff'
  on-primary-fixed: '#001a41'
  on-primary-fixed-variant: '#004493'
  secondary-fixed: '#e2e2e7'
  secondary-fixed-dim: '#c6c6cb'
  on-secondary-fixed: '#1a1c1f'
  on-secondary-fixed-variant: '#45474b'
  tertiary-fixed: '#e2e2e7'
  tertiary-fixed-dim: '#c6c6cb'
  on-tertiary-fixed: '#1a1c1f'
  on-tertiary-fixed-variant: '#45474b'
  background: '#fcf8fb'
  on-background: '#1b1b1d'
  surface-variant: '#e4e2e4'
typography:
  display:
    fontFamily: Hanken Grotesk
    fontSize: 34px
    fontWeight: '700'
    lineHeight: 41px
    letterSpacing: -0.5px
  headline-lg:
    fontFamily: Hanken Grotesk
    fontSize: 28px
    fontWeight: '700'
    lineHeight: 34px
    letterSpacing: -0.4px
  headline-md:
    fontFamily: Hanken Grotesk
    fontSize: 22px
    fontWeight: '600'
    lineHeight: 28px
  body-lg:
    fontFamily: Hanken Grotesk
    fontSize: 17px
    fontWeight: '400'
    lineHeight: 24px
  body-md:
    fontFamily: Hanken Grotesk
    fontSize: 15px
    fontWeight: '400'
    lineHeight: 20px
  label-md:
    fontFamily: Inter
    fontSize: 13px
    fontWeight: '500'
    lineHeight: 18px
    letterSpacing: 0.1px
  label-sm:
    fontFamily: Inter
    fontSize: 11px
    fontWeight: '600'
    lineHeight: 13px
    letterSpacing: 0.2px
rounded:
  sm: 0.25rem
  DEFAULT: 0.5rem
  md: 0.75rem
  lg: 1rem
  xl: 1.5rem
  full: 9999px
spacing:
  unit: 4px
  margin-mobile: 20px
  gutter-mobile: 16px
  stack-sm: 8px
  stack-md: 16px
  stack-lg: 32px
  section-gap: 48px
---

## Brand & Style

The design system is a mobile-first evolution of high-fidelity desktop aesthetics, optimized for tactile interaction and clarity on high-density displays. It blends **Modern Corporate** reliability with **Glassmorphism** to create a sense of depth and lightness. 

The target audience consists of professionals who value efficiency and premium aesthetics. The UI evokes a sense of "digital air"—uncluttered, breathable, and precise. Key visual drivers include expansive white space, subtle background blurs that preserve context during navigation, and high-contrast typography that ensures legibility in various lighting conditions.

## Colors

The palette is rooted in a pure white base to maximize the "Luminous" quality of the interface. 

- **Primary:** A vibrant Deep Blue used for calls to action, active states, and focus indicators.
- **Surface Palette:** Uses off-whites and extremely light grays to differentiate between the background and elevated cards.
- **Semantic Colors:** Adhere to standard mobile conventions (Green, Amber, Red) but are tuned for high accessibility against white backgrounds.
- **Translucency:** Backgrounds for modals and floating elements should utilize a 70-80% opacity version of the surface color combined with a heavy backdrop blur.

## Typography

This design system utilizes **Hanken Grotesk** for primary interface elements to provide a modern, sharp edge, while **Inter** is reserved for small labels and functional data where utility is paramount.

- **Scale:** Optimized for the 375pt-430pt width range.
- **Weight:** Headlines use Bold or SemiBold to create a strong visual hierarchy against generous whitespace. 
- **Tracking:** Tighten tracking slightly on larger display sizes to maintain the "Precision" aesthetic.
- **Line Height:** Generous line heights are used for body text to prevent visual fatigue on mobile screens.

## Layout & Spacing

The layout philosophy follows a **Fluid Margin** model. On mobile, a fixed margin of 20px is maintained to ensure content does not bleed into the edges of modern rounded displays.

- **Grid:** A 4-column fluid grid for mobile content.
- **Touch Targets:** Minimum touch target size is 44x44px, though 48x48px is preferred for primary actions.
- **Vertical Rhythm:** Elements are spaced in multiples of 4px. Use 16px (stack-md) for internal card padding and 32px (stack-lg) to separate distinct functional groups.
- **Safe Areas:** Strictly observe bottom home-indicator offsets and top status bar heights.

## Elevation & Depth

Depth is communicated through **Glassmorphism** and **Ambient Shadows** rather than heavy borders.

- **Level 1 (Base):** Pure white background (#FFFFFF).
- **Level 2 (Cards):** Soft white surfaces with a 1px inside stroke (10% opacity black) to define edges.
- **Level 3 (Floating):** Backdrop blur (20px to 30px radius) with a very diffused shadow (0px 8px 24px rgba(0, 0, 0, 0.06)).
- **Level 4 (Modals):** High-strength blur with a darker overlay behind the element to focus user attention.

## Shapes

The shape language is "Friendly-Modern." 

- **Small Elements (Buttons, Inputs):** 16px radius.
- **Medium Elements (Cards, Modals):** 24px radius.
- **Large Containers:** 32px radius (used sparingly for bottom sheets).
- **Consistency:** All nested elements should have their radius adjusted to maintain concentricity (Internal Radius = External Radius - Padding).

## Components

- **Buttons:** Primary buttons use a solid Deep Blue fill with white text. Secondary buttons use a subtle gray fill or a ghost style with a 1px border. All buttons have 16px rounding and a minimum height of 50px for mobile ergonomics.
- **Cards:** Utilize the glassmorphic style—24px corner radius, subtle shadow, and 16px to 20px internal padding. Content should be grouped logically with clear headings.
- **Input Fields:** Large, 52px height fields with 16px rounded corners. Use a light gray background (#F2F2F7) that transitions to a white background with a blue 2px border on focus.
- **Chips/Badges:** Pill-shaped (fully rounded) with low-saturation background colors to indicate categories or status without overwhelming the primary actions.
- **Navigation Bar:** A bottom-docked blur-background bar with active states indicated by the Primary Deep Blue.
- **Bottom Sheets:** Use for complex inputs or filtered views; features a 32px top-corner radius and a visible grab handle (40x4px, centered).