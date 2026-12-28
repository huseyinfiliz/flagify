import Extend from 'flarum/common/extenders';
import app from 'flarum/admin/app';

export default [
  new Extend.Admin().setting(() => ({
    setting: 'huseyinfiliz.flagify.threshold',
    label: app.translator.trans('huseyinfiliz-flagify.admin.settings.threshold_label'),
    type: 'number',
    default: 2,
  })),
];
