/** @type {import('tailwindcss').Config} */
export default {
    content: [
        "./frontend/views/**/*.blade.php",
        "./frontend/js/**/*.js",
    ],
    theme: {
        extend: {
            colors: {
                fleet: {
                    50:  '#eff6ff',
                    100: '#dbeafe',
                    500: '#3b82f6',
                    600: '#2563eb',
                    700: '#1d4ed8',
                    800: '#1e40af',
                    900: '#1e3a8a',
                }
            },
            fontFamily: {
                sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
            }
        },
    },
    plugins: [
        require('@tailwindcss/forms'),
    ],
}

