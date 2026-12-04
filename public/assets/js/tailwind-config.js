/**
 * PT Technodrives - Cash Advance System
 * Tailwind CSS Configuration
 */
tailwind.config = {
    corePlugins: {
        preflight: false, // Prevents Tailwind from overriding Bootstrap 5 / AdminLTE 4 base resets
    },
    theme: {
        extend: {
            colors: {
                brand: '#FF3C00',          // Official Brand Orange (action, hover, active, focus)
                brandalt: '#FF3B00',       // Primary button background
                brandhover: '#FF3D00',     // Hover & focus glow
                navy: '#050A1E',           // Primary Navy (headers, dark summary band, table headers)
                navy2: '#161A2B',          // Secondary Navy
                bodygrey: '#7A7A7A',       // Body text grey
                surface: '#F4F4F4',        // Light surface background
                cardborder: '#E1E1E1',     // Clean card border
                accent: '#FFC704',         // Yellow accent (PENDING_APPROVAL only)
                retail: {
                    orange: '#FF3C00',
                    navy: '#050A1E',
                    navy2: '#161A2B',
                    ink: '#050A1E',
                    darkInk: '#030612',
                    surface: '#E1E1E1',
                    body: '#7A7A7A',
                    bg: '#F4F4F4',
                    cyan: '#0E7490',
                }
            },
            fontFamily: {
                sans: ['"Fira Sans"', 'sans-serif'],
                head: ['"Poppins"', 'sans-serif'],
                body: ['"Fira Sans"', 'sans-serif'],
                mono: ['ui-monospace', 'SFMono-Regular', 'Menlo', 'Monaco', 'Consolas', 'monospace'],
            },
            borderRadius: {
                'sm': '4px',
                'DEFAULT': '8px',
                'md': '10px',
                'lg': '12px',
                'xl': '14px',
                '2xl': '15px',
                'full': '9999px',
                'pill': '30px',
                'card': '15px',
                'input': '12px',
                'label': '20px',
            },
            boxShadow: {
                'header': '0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px -1px rgba(0, 0, 0, 0.1)',
                'submenu': '0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1)',
                'card': '0 1px 3px 0 rgba(0, 0, 0, 0.05)',
                'focus': '0 0 0 3px rgba(255, 60, 0, 0.15)',
            },
            transitionDuration: {
                'brand': '150ms',
            }
        }
    }
};
