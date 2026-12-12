from datetime import datetime, timezone as dt_timezone
import requests
from django.utils import timezone
from core.models import Contest, ContestPerformance, Platform, UserPlatformProfile, UserSolvedProblem
from core.services.scoring import recalculate_aggregated_stats


def sync_codeforces(user, handle):
    platform, _ = Platform.objects.get_or_create(
        platform_name='Codeforces', defaults={'base_url': 'https://codeforces.com'}
    )

    info_resp = requests.get(f'https://codeforces.com/api/user.info?handles={handle}', timeout=15).json()
    if info_resp.get('status') != 'OK':
        raise ValueError(info_resp.get('comment', 'Codeforces user not found'))

    user_info = info_resp['result'][0]
    current_rating = user_info.get('rating', 0)
    max_rating = user_info.get('maxRating', current_rating)
    rank_title = user_info.get('rank', 'unrated')

    # Fetch solved problems count from user.status (up to 1000 recent submissions)
    solved_codes = set()
    status_resp = requests.get(f'https://codeforces.com/api/user.status?handle={handle}&from=1&count=1000', timeout=20).json()
    if status_resp.get('status') == 'OK':
        for sub in status_resp['result']:
            if sub.get('verdict') == 'OK':
                prob = sub.get('problem', {})
                code = f"{prob.get('contestId', '')}{prob.get('index', '')}"
                if code and code not in solved_codes:
                    solved_codes.add(code)
                    tags = ', '.join(prob.get('tags', [])[:3]) or 'General'
                    rating = prob.get('rating')
                    diff = 'Hard' if (rating and rating >= 1900) else ('Medium' if (rating and rating >= 1300) else 'Easy')
                    UserSolvedProblem.objects.get_or_create(
                        user=user,
                        platform=platform,
                        problem_code=code,
                        defaults={
                            'title': prob.get('name', code),
                            'difficulty_level': diff,
                            'topic': tags,
                            'solved_at': datetime.fromtimestamp(sub.get('creationTimeSeconds', 0), tz=dt_timezone.utc),
                        },
                    )

    profile, _ = UserPlatformProfile.objects.update_or_create(
        user=user,
        platform=platform,
        defaults={
            'handle': handle,
            'rank_title': rank_title,
            'current_rating': current_rating,
            'max_rating': max_rating,
            'problems_solved': len(solved_codes),
            'last_sync_date': timezone.now(),
        },
    )

    # Fetch contest rating history
    rating_resp = requests.get(f'https://codeforces.com/api/user.rating?handle={handle}', timeout=15).json()
    if rating_resp.get('status') == 'OK':
        for c in rating_resp['result'][-25:]:
            contest, _ = Contest.objects.get_or_create(
                platform=platform,
                name=c.get('contestName', f"CF Contest {c.get('contestId')}"),
                defaults={
                    'start_time': datetime.fromtimestamp(c.get('ratingUpdateTimeSeconds', 0), tz=dt_timezone.utc)
                },
            )
            ContestPerformance.objects.update_or_create(
                profile=profile,
                contest=contest,
                defaults={
                    'contest_rank': c.get('rank'),
                    'rating_change': (c.get('newRating', 0) - c.get('oldRating', 0)),
                    'new_rating': c.get('newRating'),
                },
            )

    recalculate_aggregated_stats(user)
    return profile
