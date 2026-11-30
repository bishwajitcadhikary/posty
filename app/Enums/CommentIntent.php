<?php

namespace App\Enums;

enum CommentIntent: string
{
    case HighValueLead = 'high_value_lead';
    case ProductQuestion = 'product_question';
    case Praise = 'praise';
    case CriticismSupport = 'criticism_support';
    case SpamAbuse = 'spam_abuse';
}
