// Tailwind mapping for the Dashboard (Next.js). Components use bg-surface text-muted etc., never raw hex.
// Booth (WPF) uses Tokens.xaml generated from the same tokens.json.
import type { Config } from "tailwindcss";

export const replicaTheme: Config["theme"] = {
  extend: {
    colors: {
      bg: "var(--bg)", surface: "var(--surface)", "surface-raised": "var(--surface-raised)",
      border: "var(--border)", "border-input": "var(--border-input)",
      text: "var(--text)", muted: "var(--text-muted)",
      accent: "var(--accent)", "on-accent": "var(--on-accent)",
      danger: "var(--danger)", success: "var(--success)", warning: "var(--warning)",
    },
    fontFamily: { sans: ["Inter", "system-ui", "sans-serif"] },
    borderRadius: { sm: "6px", md: "10px", lg: "16px", pill: "999px" },
    boxShadow: {
      card: "0 1px 2px rgba(16,24,40,.06), 0 1px 3px rgba(16,24,40,.10)",
      pop: "0 12px 32px rgba(16,24,40,.16)",
    },
  },
};
