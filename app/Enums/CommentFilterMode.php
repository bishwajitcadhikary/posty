<?php

namespace App\Enums;

enum CommentFilterMode: string
{
    case AllNonSpam = 'all_non_spam';
    case HighValueAndQuestions = 'high_value_and_questions';
    case All = 'all';
}
