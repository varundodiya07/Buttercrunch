<?php
/**
 * ButterCrunch Lightweight Multi-Language Dictionary (en / hi / gu)
 */
function bc_lang(): string {
    if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'hi', 'gu'], true)) {
        $_SESSION['bc_lang'] = $_GET['lang'];
        if (!empty($_SESSION['user_id'])) {
            try {
                bcq("UPDATE bc_user_preferences SET language = ? WHERE user_id = ?", [$_GET['lang'], (int)$_SESSION['user_id']]);
            } catch (Throwable $e) {}
        }
    }
    return $_SESSION['bc_lang'] ?? 'en';
}

function __t(string $key, ?string $fallback = null): string {
    static $dict = [
        'hi' => [
            'Shop All' => 'सभी उत्पाद',
            'Categories' => 'श्रेणियाँ',
            'Bestsellers' => 'बेस्टसेलर्स',
            'Offers' => 'ऑफर्स',
            'Our Story' => 'हमारी कहानी',
            'Contact' => 'संपर्क करें',
            'Account' => 'मेरा खाता',
            'Sign In' => 'साइन इन',
            'Wishlist' => 'पसंदीदा',
            'Cart' => 'कार्ट',
            'Bag' => 'बैग',
            'Orders' => 'ऑर्डर',
            'Home' => 'होम',
            'Shop Now' => 'अभी खरीदें',
            'Explore Collection' => 'कलेक्शन देखें',
            'Add to Bag' => 'बैग में जोड़ें',
            'Buy Now' => 'अभी खरीदें',
            'Sold Out' => 'स्टॉक समाप्त',
            'Search cookies, flavours, ingredients…' => 'कुकीज़, फ्लेवर या सामग्री खोजें…',
            'My Account' => 'मेरा खाता',
            'Deliver to' => 'डिलीवरी पिन',
            'Free Delivery' => 'मुफ़्त डिलीवरी',
            'Proceed to Checkout' => 'चेकआउट पर जाएं',
        ],
        'gu' => [
            'Shop All' => 'બધી પ્રોડક્ટ્સ',
            'Categories' => 'કેટેગરીઝ',
            'Bestsellers' => 'બેસ્ટસેલર્સ',
            'Offers' => 'ઓફર્સ',
            'Our Story' => 'અમારી વાર્તા',
            'Contact' => 'સંપર્ક કરો',
            'Account' => 'મારું ખાતું',
            'Sign In' => 'સાઇન ઇન',
            'Wishlist' => 'વિશલિસ્ટ',
            'Cart' => 'કાર્ટ',
            'Bag' => 'બેગ',
            'Orders' => 'ઓર્ડર્સ',
            'Home' => 'હોમ',
            'Shop Now' => 'હવે ખરીદો',
            'Explore Collection' => 'કલેક્શન જુઓ',
            'Add to Bag' => 'બેગમાં ઉમેરો',
            'Buy Now' => 'હવે ખરીદો',
            'Sold Out' => 'સ્ટોક પૂરો',
            'Search cookies, flavours, ingredients…' => 'કૂકીઝ, ફ્લેવર કે સામગ્રી શોધો…',
            'My Account' => 'મારું ખાતું',
            'Deliver to' => 'ડિલિવરી પિન',
            'Free Delivery' => 'મફત ડિલિવરી',
            'Proceed to Checkout' => 'ચેકઆઉટ પર જાઓ',
        ]
    ];
    $lang = bc_lang();
    if ($lang !== 'en' && isset($dict[$lang][$key])) {
        return $dict[$lang][$key];
    }
    return $fallback ?? $key;
}
