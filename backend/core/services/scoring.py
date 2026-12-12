from django.db.models import Sum
from core.models import AggregatedStats, ContestPerformance, UserPlatformProfile, UserSolvedProblem


def recalculate_aggregated_stats(user):
    """Recalculate unified CP metrics for a user across all linked platforms."""
    profiles = UserPlatformProfile.objects.filter(user=user).select_related('platform')

    total_solved_profiles = profiles.aggregate(total=Sum('problems_solved'))['total'] or 0
    logged_solved = UserSolvedProblem.objects.filter(user=user).count()
    total_solved = max(total_solved_profiles, logged_solved)

    total_contests = ContestPerformance.objects.filter(profile__user=user).count()

    highest_profile = profiles.order_by('-current_rating').first()
    highest_platform = highest_profile.platform if highest_profile and highest_profile.current_rating else None
    max_rating = max((p.current_rating or 0 for p in profiles), default=0)

    # Consistency score (0-100): based on contests participated and active platforms
    consistency_score = min(100.0, round(total_contests * 4.5 + profiles.count() * 10.0, 2))
    # Problem solving score (0-100): based on total problems solved
    problem_solving_score = min(100.0, round(total_solved * 0.25, 2))
    # Composite skill index (0-100): weighted blend of rating, problems, consistency
    rating_component = min(100.0, (max_rating / 2400.0) * 100.0) if max_rating > 0 else 0.0
    composite_score = round(0.45 * rating_component + 0.35 * problem_solving_score + 0.20 * consistency_score, 2)

    stats, _ = AggregatedStats.objects.update_or_create(
        user=user,
        defaults={
            'total_problems_solved': total_solved,
            'total_contests': total_contests,
            'highest_platform': highest_platform,
            'consistency_score': consistency_score,
            'problem_solving_score': problem_solving_score,
            'composite_score': composite_score,
        },
    )
    return stats
