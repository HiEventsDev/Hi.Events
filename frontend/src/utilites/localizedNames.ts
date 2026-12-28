import {i18n} from "@lingui/core";
import {toIntlLocale} from "../locales.ts";
import {currencies} from "../../data/currencies.ts";
import countries from "../../data/countries.json";

export interface NamedOption {
    value: string;
    label: string;
}

const activeIntlLocale = (): string => toIntlLocale(i18n.locale) ?? 'en';

const displayNames = (type: 'currency' | 'region'): Intl.DisplayNames | null => {
    try {
        return new Intl.DisplayNames([activeIntlLocale(), 'en'], {type, fallback: 'none'});
    } catch {
        return null;
    }
};

const nameOf = (names: Intl.DisplayNames | null, code: string, fallback: string): string => {
    try {
        return names?.of(code) ?? fallback;
    } catch {
        return fallback;
    }
};

const byLabel = (a: NamedOption, b: NamedOption) => a.label.localeCompare(b.label, activeIntlLocale());

const currencyOptionsByLocale = new Map<string, NamedOption[]>();
const countryOptionsByLocale = new Map<string, NamedOption[]>();

const buildCurrencyOptions = (): NamedOption[] => {
    const names = displayNames('currency');

    return Object.entries(currencies)
        .map(([englishName, code]) => ({value: code, label: nameOf(names, code, englishName)}))
        .sort(byLabel);
};

const buildCountryOptions = (): NamedOption[] => {
    const names = displayNames('region');
    const list = countries as NamedOption[];

    return [
        ...list.filter(country => !country.value),
        ...list
            .filter(country => country.value)
            .map(country => ({value: country.value, label: nameOf(names, country.value, country.label)}))
            .sort(byLabel),
    ];
};

const cachedForLocale = (cache: Map<string, NamedOption[]>, build: () => NamedOption[]): NamedOption[] => {
    const locale = activeIntlLocale();
    const cached = cache.get(locale);
    if (cached) {
        return cached;
    }

    const options = build();
    cache.set(locale, options);
    return options;
};

export const getCurrencyOptions = (): NamedOption[] => cachedForLocale(currencyOptionsByLocale, buildCurrencyOptions);

export const getCountryOptions = (): NamedOption[] => cachedForLocale(countryOptionsByLocale, buildCountryOptions);
