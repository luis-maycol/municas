import logoMuniCAS from '../../images/logo-municas.png';

/**
 * Logotipo de MuniCAS. El archivo actual es provisional (docs/design.md,
 * «Pendiente»): se reemplaza por el SVG definitivo sin cambiar este componente.
 */
export default function LogoMuniCAS({ className }: { className?: string }) {
    return (
        <img
            src={logoMuniCAS}
            alt="Logotipo de MuniCAS"
            width={600}
            height={480}
            className={className}
        />
    );
}
