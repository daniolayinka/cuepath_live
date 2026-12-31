export function workspaceCardImageKey(images) {
    if (images?.feature_workspace_member?.asset_id && !images?.feature_workspace_owner?.asset_id) {
        return "feature_workspace_member";
    }

    return "feature_workspace_owner";
}
