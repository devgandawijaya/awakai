/** @type {import('tailwindcss').Config} */
export default {
  content: [
    "./index.html",
    "./src/**/*.{js,ts,jsx,tsx}",
  ],
  theme: {
    extend: {
      colors: {
        brand: {
          50: '#EEF2FF',
          100: '#E0E7FF',
          200: '#C7D2FE',
          300: '#A5B4FC',
          400: '#818CF8',
          500: '#6366F1',
          600: '#4F46E5', // Primary Indigo
          700: '#4338CA',
          800: '#3730A3',
          900: '#312E81',
        },
        accent: {
          purple: '#7C3AED',
          blue: '#2563EB',
          cyan: '#06B6D4',
        },
        navy: {
          800: '#1E293B',
          900: '#0F172A', // Secondary Dark Navy
          950: '#020617',
        }
      },
    },
  },
  plugins: [],
}
