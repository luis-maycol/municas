import LogoMuniCAS from '@/components/logo-municas';

/**
 * Logo del menú lateral: símbolo de 36 px + nombre de 20 px. Con el menú
 * contraído queda solo el símbolo (32 px, el alto del botón) y el nombre se
 * conserva para el lector de pantalla.
 */
export default function AppLogo() {
    return (
        <LogoMuniCAS
            tamano="menu"
            claseSimbolo="group-data-[collapsible=icon]:h-8"
            claseTexto="group-data-[collapsible=icon]:sr-only"
        />
    );
}
