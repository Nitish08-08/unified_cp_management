from rest_framework import serializers
from core.models import (
    AggregatedStats,
    AIConversation,
    AIMessage,
    AIPlanTask,
    AIPracticePlan,
    ContestPerformance,
    MentorGoal,
    MentorNote,
    MentorStudentAssignment,
    Platform,
    User,
    UserPlatformProfile,
    UserSolvedProblem,
)


class UserSerializer(serializers.ModelSerializer):
    class Meta:
        model = User
        fields = ['id', 'name', 'email', 'role', 'join_date']


class PlatformSerializer(serializers.ModelSerializer):
    class Meta:
        model = Platform
        fields = ['id', 'platform_name', 'base_url']


class UserPlatformProfileSerializer(serializers.ModelSerializer):
    platform_name = serializers.CharField(source='platform.platform_name', read_only=True)
    base_url = serializers.CharField(source='platform.base_url', read_only=True)

    class Meta:
        model = UserPlatformProfile
        fields = [
            'id', 'platform', 'platform_name', 'base_url', 'handle',
            'rank_title', 'current_rating', 'max_rating', 'problems_solved', 'last_sync_date',
        ]


class AggregatedStatsSerializer(serializers.ModelSerializer):
    highest_platform_name = serializers.CharField(source='highest_platform.platform_name', read_only=True, default=None)

    class Meta:
        model = AggregatedStats
        fields = [
            'total_problems_solved', 'total_contests', 'highest_platform_name',
            'consistency_score', 'problem_solving_score', 'composite_score', 'last_updated',
        ]


class ContestPerformanceSerializer(serializers.ModelSerializer):
    contest_name = serializers.CharField(source='contest.name', read_only=True)
    platform_name = serializers.CharField(source='contest.platform.platform_name', read_only=True)
    start_time = serializers.DateTimeField(source='contest.start_time', read_only=True)

    class Meta:
        model = ContestPerformance
        fields = ['id', 'contest_name', 'platform_name', 'start_time', 'contest_rank', 'rating_change', 'new_rating']


class UserSolvedProblemSerializer(serializers.ModelSerializer):
    platform_name = serializers.CharField(source='platform.platform_name', read_only=True)

    class Meta:
        model = UserSolvedProblem
        fields = ['id', 'platform', 'platform_name', 'problem_code', 'title', 'difficulty_level', 'topic', 'solved_at']


class MentorStudentAssignmentSerializer(serializers.ModelSerializer):
    mentor_name = serializers.CharField(source='mentor.name', read_only=True)
    mentor_email = serializers.CharField(source='mentor.email', read_only=True)
    student_name = serializers.CharField(source='student.name', read_only=True)
    student_email = serializers.CharField(source='student.email', read_only=True)

    class Meta:
        model = MentorStudentAssignment
        fields = ['id', 'mentor', 'mentor_name', 'mentor_email', 'student', 'student_name', 'student_email', 'status', 'invited_at', 'responded_at']


class MentorNoteSerializer(serializers.ModelSerializer):
    mentor_name = serializers.CharField(source='mentor.name', read_only=True)

    class Meta:
        model = MentorNote
        fields = ['id', 'mentor', 'mentor_name', 'student', 'note_text', 'created_at']


class MentorGoalSerializer(serializers.ModelSerializer):
    class Meta:
        model = MentorGoal
        fields = ['id', 'mentor', 'student', 'goal_title', 'target_problems', 'target_rating', 'target_date', 'status', 'created_at']


class AIMessageSerializer(serializers.ModelSerializer):
    class Meta:
        model = AIMessage
        fields = ['id', 'role', 'content', 'metadata', 'created_at']


class AIConversationSerializer(serializers.ModelSerializer):
    messages = AIMessageSerializer(many=True, read_only=True)

    class Meta:
        model = AIConversation
        fields = ['id', 'title', 'created_at', 'updated_at', 'messages']


class AIPlanTaskSerializer(serializers.ModelSerializer):
    class Meta:
        model = AIPlanTask
        fields = ['id', 'day_number', 'topic', 'task_description', 'is_completed', 'completed_at']


class AIPracticePlanSerializer(serializers.ModelSerializer):
    tasks = AIPlanTaskSerializer(many=True, read_only=True)

    class Meta:
        model = AIPracticePlan
        fields = ['id', 'title', 'duration_days', 'objective', 'status', 'created_at', 'tasks']
