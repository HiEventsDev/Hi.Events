export const getDecimalSeparator = (intlLocale?: string): string => new Intl.NumberFormat(intlLocale)
    .formatToParts(1.1)
    .find((part) => part.type === "decimal")?.value ?? ".";
