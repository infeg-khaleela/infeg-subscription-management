<?php
namespace App;
final class Currency {
    public const LIST = ['INR'=>'Indian Rupee','USD'=>'US Dollar','EUR'=>'Euro','GBP'=>'British Pound','AED'=>'UAE Dirham','SGD'=>'Singapore Dollar','AUD'=>'Australian Dollar','CAD'=>'Canadian Dollar','JPY'=>'Japanese Yen','CNY'=>'Chinese Yuan','HKD'=>'Hong Kong Dollar','NZD'=>'New Zealand Dollar','CHF'=>'Swiss Franc','SAR'=>'Saudi Riyal','QAR'=>'Qatari Riyal','KWD'=>'Kuwaiti Dinar','BHD'=>'Bahraini Dinar','OMR'=>'Omani Rial','MYR'=>'Malaysian Ringgit','THB'=>'Thai Baht','IDR'=>'Indonesian Rupiah','PHP'=>'Philippine Peso','VND'=>'Vietnamese Dong','KRW'=>'South Korean Won','LKR'=>'Sri Lankan Rupee','NPR'=>'Nepalese Rupee','BDT'=>'Bangladeshi Taka','PKR'=>'Pakistani Rupee','ZAR'=>'South African Rand','NGN'=>'Nigerian Naira','KES'=>'Kenyan Shilling','EGP'=>'Egyptian Pound','TRY'=>'Turkish Lira','RUB'=>'Russian Ruble','BRL'=>'Brazilian Real','MXN'=>'Mexican Peso','ARS'=>'Argentine Peso','CLP'=>'Chilean Peso','COP'=>'Colombian Peso','SEK'=>'Swedish Krona','NOK'=>'Norwegian Krone','DKK'=>'Danish Krone','PLN'=>'Polish Zloty','CZK'=>'Czech Koruna','HUF'=>'Hungarian Forint','ILS'=>'Israeli Shekel','UAH'=>'Ukrainian Hryvnia'];
    private const SYM = ['INR'=>'₹','USD'=>'$','EUR'=>'€','GBP'=>'£','JPY'=>'¥','CNY'=>'CN¥','AUD'=>'A$','CAD'=>'C$','SGD'=>'S$','HKD'=>'HK$','NZD'=>'NZ$','KRW'=>'₩','THB'=>'฿','PHP'=>'₱','VND'=>'₫','TRY'=>'₺','RUB'=>'₽','BRL'=>'R$','ILS'=>'₪','NGN'=>'₦','BDT'=>'৳','PLN'=>'zł'];
    public static function fmt(int $minor, string $code): string {
        return (self::SYM[$code] ?? $code . ' ') . number_format($minor / 100, 2);
    }
}
