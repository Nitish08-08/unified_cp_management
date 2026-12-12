import re
import requests
from bs4 import BeautifulSoup
from django.utils import timezone
from core.models import Platform, UserPlatformProfile
from core.services.scoring import recalculate_aggregated_stats


def sync_codechef(user, handle):
    platform, _ = Platform.objects.get_or_create(
        platform_name='CodeChef', defaults={'base_url': 'https://www.codechef.com'}
    )

    resp = requests.get(
        f'https://www.codechef.com/users/{handle}',
        headers={'User-Agent': 'Mozilla/5.0'},
        timeout=15,
    )
    if resp.status_code != 200:
        raise ValueError(f'CodeChef user "{handle}" not found (HTTP {resp.status_code})')

    soup = BeautifulSoup(resp.text, 'html.parser')
    rating_el = soup.select_one('.rating-number')
    if not rating_el:
        raise ValueError(f'Could not parse CodeChef profile for "{handle}"')

    current_rating = int(re.sub(r'\D', '', rating_el.get_text()) or 0)
    stars_el = soup.select_one('.rating-star')
    rank_title = stars_el.get_text(strip=True) if stars_el else 'Unrated'

    # Parse problems solved count
    solved_count = 0
    for h3 in soup.select('h3'):
        text = h3.get_text(strip=True)
        if 'Total Problems Solved' in text or 'Problems Solved' in text:
            m = re.search(r'(\d+)', text)
            if m:
                solved_count = int(m.group(1))
                break

    existing = UserPlatformProfile.objects.filter(user=user, platform=platform).first()
    max_rating = max(current_rating, existing.max_rating or 0) if existing else current_rating

    profile, _ = UserPlatformProfile.objects.update_or_create(
        user=user,
        platform=platform,
        defaults={
            'handle': handle,
            'rank_title': rank_title,
            'current_rating': current_rating,
            'max_rating': max_rating,
            'problems_solved': solved_count,
            'last_sync_date': timezone.now(),
        },
    )

    recalculate_aggregated_stats(user)
    return profile
