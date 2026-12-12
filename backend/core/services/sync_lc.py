import requests
from django.utils import timezone
from core.models import Platform, UserPlatformProfile
from core.services.scoring import recalculate_aggregated_stats

LEETCODE_GRAPHQL_URL = 'https://leetcode.com/graphql'

QUERY = """
query getUserProfile($username: String!) {
  matchedUser(username: $username) {
    username
    profile {
      ranking
    }
    submitStatsGlobal {
      acSubmissionNum {
        difficulty
        count
      }
    }
  }
  userContestRanking(username: $username) {
    rating
    attendedContestsCount
    globalRanking
  }
}
"""


def sync_leetcode(user, handle):
    platform, _ = Platform.objects.get_or_create(
        platform_name='LeetCode', defaults={'base_url': 'https://leetcode.com'}
    )

    resp = requests.post(
        LEETCODE_GRAPHQL_URL,
        json={'query': QUERY, 'variables': {'username': handle}},
        headers={'Content-Type': 'application/json', 'Referer': 'https://leetcode.com'},
        timeout=15,
    )
    data = resp.json().get('data', {})
    matched = data.get('matchedUser')
    if not matched:
        raise ValueError(f'LeetCode user "{handle}" not found')

    ac_stats = matched.get('submitStatsGlobal', {}).get('acSubmissionNum', [])
    total_solved = 0
    for item in ac_stats:
        if item.get('difficulty') == 'All':
            total_solved = item.get('count', 0)
            break

    contest_ranking = data.get('userContestRanking') or {}
    rating = int(round(contest_ranking.get('rating') or 0))
    global_rank = matched.get('profile', {}).get('ranking')
    rank_title = f'Rank #{global_rank}' if global_rank else 'Active'

    existing = UserPlatformProfile.objects.filter(user=user, platform=platform).first()
    max_rating = max(rating, existing.max_rating or 0) if existing else rating

    profile, _ = UserPlatformProfile.objects.update_or_create(
        user=user,
        platform=platform,
        defaults={
            'handle': handle,
            'rank_title': rank_title,
            'current_rating': rating,
            'max_rating': max_rating,
            'problems_solved': total_solved,
            'last_sync_date': timezone.now(),
        },
    )

    recalculate_aggregated_stats(user)
    return profile
