<?php

namespace QalamCaptcha;

final class SpamLists
{
    public const SHORTENERS = [
        'bit.ly', 'bitly.com', 'tinyurl.com', 't.co', 'goo.gl', 'ow.ly', 'is.gd', 'v.gd', 'buff.ly', 'rebrand.ly',
        'cutt.ly', 'shorturl.at', 'tiny.cc', 'rb.gy', 't.ly', 's.id', 'lnkd.in', 'adf.ly', 'bl.ink', 'short.io',
        'tiny.one', 'shorte.st', 'clck.ru', 'qr.ae', 'u.to', 'x.co', 'soo.gd', 'urlz.fr', 'gg.gg', 'trib.al',
    ];

    public const DISPOSABLE = [
        'mailinator.com', 'guerrillamail.com', 'guerrillamail.net', 'guerrillamail.org', 'sharklasers.com', 'grr.la',
        '10minutemail.com', '10minutemail.net', 'temp-mail.org', 'tempmail.com', 'tempmail.net', 'tempmailo.com',
        'temp-mail.io', 'throwawaymail.com', 'yopmail.com', 'yopmail.net', 'yopmail.fr', 'trashmail.com', 'trashmail.de',
        'getnada.com', 'nada.email', 'dispostable.com', 'maildrop.cc', 'mailnesia.com', 'mintemail.com', 'mohmal.com',
        'emailondeck.com', 'fakeinbox.com', 'fakemail.net', 'mailcatch.com', 'spamgourmet.com', 'spambox.us',
        'mytemp.email', 'tempinbox.com', 'tempr.email', 'discard.email', 'burnermail.io', 'mail.tm', 'moakt.com',
        'emailfake.com', 'luxusmail.org', 'inboxkitten.com', 'mailpoof.com', 'mvrht.net', 'harakirimail.com',
        'getairmail.com', 'dropmail.me', 'spam4.me', 'tmail.ws', 'tmpmail.org',
        'tmpmail.net', 'crazymailing.com', 'mailsac.com', 'emltmp.com', 'minuteinbox.com',
    ];
}
