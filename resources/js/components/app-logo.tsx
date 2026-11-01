import LogoMuniCAS from '@/components/logo-municas';

/**
 * Logo del menú lateral: emblema de 36 px + nombre de 20 px. Con el menú
 * contraído queda solo el símbolo simplificado (`favicon.svg`, 32 px) y el
 * nombre se conserva para el lector de pantalla.
 */
export default function AppLogo() {
    return <LogoMuniCAS tamano="menu" compactoAlContraerElMenu />;
}
