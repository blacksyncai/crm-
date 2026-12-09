                <div class="ws-bell" data-ws-bell>
                    <button type="button" class="ws-chrome-btn" data-ws-bell-toggle title="@lang('workspace::app.notifications.title')" aria-haspopup="true">
                        @include('workspace::partials.icon', ['name' => 'bell'])
                        <span class="ws-bell-count" data-ws-bell-count @if (! $wsUnread) hidden @endif>{{ $wsUnread > 99 ? '99+' : $wsUnread }}</span>
                    </button>
                    <div class="ws-bell-panel" data-ws-bell-panel hidden>
                        <div class="ws-bell-head">
                            <strong>@lang('workspace::app.notifications.title')</strong>
                            <button type="button" class="ws-btn is-ghost is-sm" data-ws-bell-read-all>@lang('workspace::app.notifications.mark-all-read')</button>
                        </div>
                        <div class="ws-bell-list" data-ws-bell-list>
                            <div class="ws-empty-line">@lang('workspace::app.common.loading')</div>
                        </div>
                        <div class="ws-bell-foot">
                            <a href="{{ route('admin.workspace.notifications.index') }}">@lang('workspace::app.notifications.view-all')</a>
                            <a href="{{ route('admin.workspace.settings.notifications.edit') }}">@lang('workspace::app.notifications.preferences')</a>
                        </div>
                    </div>
                </div>
