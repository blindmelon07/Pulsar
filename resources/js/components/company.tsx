import { cn } from '@/lib/utils';

/**
 * Company (employer) details from the company settings page, shared with every printout.
 */
export type Company = {
    name: string;
    tin: string | null;
    rdo: string | null;
    address: string | null;
    zip: string | null;
    phone: string | null;
    email: string | null;
    signatory_name: string | null;
    signatory_title: string | null;
    logo_url: string | null;
};

/**
 * The company logo, if one was uploaded.
 */
export function CompanyLogo({
    company,
    className,
}: {
    company: Company;
    className?: string;
}) {
    if (!company.logo_url) {
        return null;
    }

    return (
        <img
            src={company.logo_url}
            alt=""
            className={cn('h-12 w-auto object-contain', className)}
        />
    );
}
