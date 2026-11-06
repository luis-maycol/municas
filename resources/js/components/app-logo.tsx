import LogoMuniCAS from '@/components/logo-municas';

/**
 * Logo del menú lateral: símbolo simplificado de 36 px (menos de 48 px) +
 * nombre de 20 px. Con el menú contraído queda solo el símbolo a 32 px y el
 * nombre se conserva para el lector de pantalla.
 */
export default function AppLogo() {
    return <LogoMuniCAS tamano="menu" contraibleEnElMenu />;
}
