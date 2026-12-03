<?php

namespace App\Enums;

enum PostDisk: string
{
    case AmazonS3           = 'amazon_s3';

    case MicrosoftAzure     = 'microsoft_azure';

    case Local              = 'local';

    case Supabase           = 'supabase';
}
