import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import FlagifyPage from './components/FlagifyPage';

export default [
  new Extend.Admin()
    .page(FlagifyPage)
    .permission(
      () => ({
        icon: 'fas fa-shield-alt',
        label: app.translator.trans('huseyinfiliz-flagify.admin.permissions.bypass_flagify_label'),
        permission: 'discussion.bypassFlagify',
      }),
      'moderate',
      60
    ),
];
