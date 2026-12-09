<?php

namespace App\Enums;

enum BioBlockType: string
{
    case Link = 'link';
    case Header = 'header';
    case SocialIcons = 'social_icons';
    case Text = 'text';
    case Image = 'image';
    case Embed = 'embed';
}
