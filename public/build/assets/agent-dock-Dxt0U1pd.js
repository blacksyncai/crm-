var rn=Object.defineProperty;var on=(t,a,o)=>a in t?rn(t,a,{enumerable:!0,configurable:!0,writable:!0,value:o}):t[a]=o;var se=(t,a,o)=>on(t,typeof a!="symbol"?a+"":a,o);import{r as u,j as n,c as ln}from"./index-Bk8vT4bD.js";import{u as cn,A as un,m as At,a as hn,b as lt}from"./arrow-up-CPkB0FwZ.js";import{S as dn}from"./sparkles-CvoYp9px.js";import{c as Fe,X as Gt,C as yt,M as fn}from"./x-iMidCKxc.js";import"./_commonjsHelpers-CqkleIqs.js";const Kt={name:"copy",size:24,node:[["rect",{width:"14",height:"14",x:"8",y:"8",rx:"2",ry:"2",key:"17jyea"}],["path",{d:"M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2",key:"zix9uf"}]]};Kt.node;const pn=Fe(Kt),Xt={name:"mic-off",size:24,node:[["path",{d:"M12 19v3",key:"npa21l"}],["path",{d:"M15 9.34V5a3 3 0 0 0-5.68-1.33",key:"1gzdoj"}],["path",{d:"M16.95 16.95A7 7 0 0 1 5 12v-2",key:"cqa7eg"}],["path",{d:"M18.89 13.23A7 7 0 0 0 19 12v-2",key:"16hl24"}],["path",{d:"m2 2 20 20",key:"1ooewy"}],["path",{d:"M9 9v3a3 3 0 0 0 5.12 2.12",key:"r2i35w"}]]};Xt.node;const mn=Fe(Xt),$t={name:"mic",size:24,node:[["path",{d:"M12 19v3",key:"npa21l"}],["path",{d:"M19 10v2a7 7 0 0 1-14 0v-2",key:"1vc78b"}],["rect",{x:"9",y:"2",width:"6",height:"13",rx:"3",key:"s6n7sd"}]]};$t.node;const gn=Fe($t),Jt={name:"square-check-big",size:24,node:[["path",{d:"M21 10.656V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h12.344",key:"2acyp4"}],["path",{d:"m9 11 3 3L22 4",key:"1pflzl"}]],aliases:["check-square"]};Jt.node;const yn=Fe(Jt),Vt={name:"square",size:24,node:[["rect",{width:"18",height:"18",x:"3",y:"3",rx:"2",key:"afitv7"}]]};Vt.node;const Tt=Fe(Vt),Qt={name:"volume-2",size:24,node:[["path",{d:"M11 4.702a.705.705 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.705.705 0 0 0 11 19.298z",key:"uqj9uw"}],["path",{d:"M16 9a5 5 0 0 1 0 6",key:"1q6k2b"}],["path",{d:"M19.364 18.364a9 9 0 0 0 0-12.728",key:"ijwkga"}]]};Qt.node;const xn=Fe(Qt),Zt={name:"volume-x",size:24,node:[["path",{d:"M11 4.702a.7.7 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.7.7 0 0 0 11 19.298z",key:"1p7khw"}],["path",{d:"m16.5 14.5 5-5",key:"cul3yw"}],["path",{d:"m16.5 9.5 5 5",key:"1akey5"}]]};Zt.node;const wn=Fe(Zt);function en(t){let a=t;return()=>{a=a+1831565813|0;let o=Math.imul(a^a>>>15,1|a);return o=o+Math.imul(o^o>>>7,61|o)^o,((o^o>>>14)>>>0)/4294967296}}const bn=t=>Math.min(1,Math.max(0,t));function xt(t,a,o){const c=bn((o-t)/(a-t));return c*c*(3-2*c)}function ct(t,a,o){const c=Math.max(o-Math.abs(t-a),0)/o;return Math.max(t,a)+c*c*o*.25}function tn(t){const a=Math.hypot(t[0],t[1],t[2])||1;return[t[0]/a,t[1]/a,t[2]/a]}function nn(t,a){const o=new Float32Array(t*3),c=new Float32Array(t*3);for(let h=0;h<t;h++){const[y,g]=a(h);o.set(y,h*3),c.set(g,h*3)}return{pos:o,nor:c}}const ut=1,vn=-1.1,tt=.05,wt=.16,Ze=-.1;function Ge(t){const a=(t-.5)/.5;let o=0,c=0;if(Math.abs(a)<1){const g=Math.sqrt(1-a*a);o=.37*g*(1+.3*a),c=.42*g*(1+.2*a)}let h=0,y=0;if(t<.3){const g=wt+(Ze-t)*1.9;h=-ct(-ct(wt,g,.16),-1,.3),y=wt+.14*xt(Ze,Ze-.5,t)}return{rx:ct(o,h,.03),rz:ct(c,y,.03),cz:-.03+.07*xt(-.1,.25,t),n:2+.6*xt(Ze-.05,Ze-.55,t)}}function et(t,a){const{rx:o,rz:c,cz:h,n:y}=Ge(t),g=Math.cos(a),l=Math.sin(a),S=2/y;return[o*Math.sign(g)*Math.abs(g)**S,t,h+c*Math.sign(l)*Math.abs(l)**S]}function Sn(t){const a=en(7),o=600,c=(ut-vn)/o,h=new Float32Array(o);let y=0;for(let l=0;l<o;l++){const S=Ge(ut-l*c),R=Ge(ut-(l+1)*c),w=S.rx+S.rz+R.rx+R.rz,x=Math.hypot(c,(R.rx+R.rz-S.rx-S.rz)/2);y+=w*x,h[l]=y}const g=.004;return nn(t,()=>{const l=a()*y;let S=0,R=o-1;for(;S<R;){const I=S+R>>1;h[I]<l?S=I+1:R=I}const w=ut-(S+a())*c,{rx:x,rz:P}=Ge(w),p=Math.max(x,P)||1;let d=0;for(let I=0;I<12;I++){d=a()*Math.PI*2;const $=Math.hypot(x*Math.sin(d),P*Math.cos(d));if(a()*p<=$)break}const M=et(w,d),k=et(w,d+g),j=et(w,d-g),H=et(w+g,d),Y=et(w-g,d),J=[k[0]-j[0],k[1]-j[1],k[2]-j[2]],F=[H[0]-Y[0],H[1]-Y[1],H[2]-Y[2]];let Q=tn([J[1]*F[2]-J[2]*F[1],J[2]*F[0]-J[0]*F[2],J[0]*F[1]-J[1]*F[0]]);return M[0]*Q[0]+(Math.max(0,w-.5)+.05)*Q[1]+(M[2]-Ge(w).cz)*Q[2]<0&&(Q=[-Q[0],-Q[1],-Q[2]]),M[1]+=tt,[M,Q]})}const Ae={x:.15,y:tt+.47,halfWidth:.066,halfHeight:.02};function kn(t){const a=en(83);return nn(t,o=>{const c=o%2===0?1:-1;let h=0,y=0;do h=a()*2-1,y=a()*2-1;while(Math.abs(y)>(1-h*h)**.7);const g=c*(Ae.x+h*Ae.halfWidth),l=Ae.y+y*Ae.halfHeight+.012*h,{rx:S,rz:R,cz:w,n:x}=Ge(l-tt),p=(1-Math.min(.999,Math.abs(g)/S)**x)**(1/x),d=w+R*p+.006;return[[g,l,d],tn([g/(S*S),0,R*p/(R*R)])]})}const jn=-.72,En=1,An=`
attribute vec3 aPos;
attribute vec3 aNor;
attribute vec3 aSeed;
attribute float aKind;  // 0: the surface. 1: an eye. 2: a halo ring. 3: an arm. 4: a hand.
attribute vec3 aArm;    // limbs only. x: how far along (0 shoulder..1 hand, or along a line/ring), y: around or across, z: which arm (0 right, 1 left)

uniform vec2 uCenter;
uniform vec2 uScale;
uniform float uSize;
uniform float uTime;

uniform vec2 uBody;     // yaw, pitch of the whole figure
uniform vec2 uHead;     // extra yaw, pitch of the head, bending at the neck
uniform float uRoll;    // sideways tilt of the head, bending at the neck
uniform vec3 uPointer;  // xy: where it is, in shape units; z: presence 0..1
uniform vec2 uRipple;   // seconds since it started, strength

uniform float uListen;
uniform float uThink;
uniform float uGrid;
uniform float uRows;
uniform float uBars;
uniform float uVoice;
uniform float uEyes;
uniform float uHalo;
uniform float uHaloStyle;   // which ring: see the HALO block
uniform float uSpeak;
uniform float uGlitch;
uniform float uSleep;
uniform float uShed;
uniform float uLevel;   // how loud the microphone is right now, 0..1
uniform vec2 uMouth;    // x: how open, 0..1, or below 0 when nothing drives it; y: width, 1 = neutral

uniform vec4 uArmA0;    // hand x, hand y, reach, bend
uniform vec4 uArmA1;
uniform vec4 uArmB0;    // line end x, line end y, line, ring
uniform vec4 uArmB1;
uniform vec4 uArmC0;    // dust, warm, occlude, -
uniform vec4 uArmC1;
uniform vec4 uRect0;    // the rectangle a ring goes round: left, top, right, bottom (y up)
uniform vec4 uRect1;
uniform vec4 uOcc;      // the rectangle the figure stands behind, same order
uniform vec2 uOccOn;    // x: how hidden the bust is inside it, y: the band limbs show in
uniform vec4 uHug;      // the rectangle the body pours itself round: left, top, right, bottom (y up)
uniform vec3 uHugOn;    // x: how far round the frame has grown, y: the scan line across it, z: the scan line's height
uniform vec3 uHugFlow;  // x: how much the frame is moving, 0 still..1 flowing; y: how far it has flowed; z: its corner radius
uniform float uPx;      // one CSS pixel, in shape units
uniform float uDpr;
uniform float uDensity; // light per grain; less when the figure is drawn small

varying float vAlpha;
varying vec3 vColor;

const float CAMERA = 5.0;
const float CHIN = ${tt.toFixed(3)};
const float HUG_CUT = ${jn.toFixed(3)};
const float HUG_SINK = 0.3;
uniform float uHugGain;
const vec2 EYE = vec2(${Ae.x.toFixed(3)}, ${Ae.y.toFixed(3)});
const vec2 EYE_HALF = vec2(${Ae.halfWidth.toFixed(3)}, ${Ae.halfHeight.toFixed(3)});

float hash(float n) {
  return fract(sin(n * 12.9898) * 43758.5453);
}

vec2 roundRect(float s, vec4 r, float k) {
  vec2 c = vec2(r.x + r.z, r.y + r.w) * 0.5;
  vec2 h = max(vec2(r.z - r.x, r.y - r.w) * 0.5, vec2(0.0001));
  k = min(k, min(h.x, h.y));
  float sx = h.x - k;
  float sy = h.y - k;
  float arc = 1.5708 * k;
  float total = 4.0 * sx + 4.0 * sy + 4.0 * arc;
  float d = fract(s) * total;
  float e1 = sy;
  float e2 = e1 + arc;
  float e3 = e2 + 2.0 * sx;
  float e4 = e3 + arc;
  float e5 = e4 + 2.0 * sy;
  float e6 = e5 + arc;
  float e7 = e6 + 2.0 * sx;
  float e8 = e7 + arc;
  vec2 q = vec2(-h.x, -sy + d - e8);
  if (d < e1) q = vec2(-h.x, d);
  else if (d < e2) q = vec2(-sx, sy) + k * vec2(cos(3.1416 - (d - e1) / k), sin(3.1416 - (d - e1) / k));
  else if (d < e3) q = vec2(-sx + d - e2, h.y);
  else if (d < e4) q = vec2(sx, sy) + k * vec2(cos(1.5708 - (d - e3) / k), sin(1.5708 - (d - e3) / k));
  else if (d < e5) q = vec2(h.x, sy - (d - e4));
  else if (d < e6) q = vec2(sx, -sy) + k * vec2(cos(-(d - e5) / k), sin(-(d - e5) / k));
  else if (d < e7) q = vec2(sx - (d - e6), -h.y);
  else if (d < e8) q = vec2(-sx, -sy) + k * vec2(cos(-1.5708 - (d - e7) / k), sin(-1.5708 - (d - e7) / k));
  return c + q;
}

vec3 turn(vec3 v, vec2 by) {
  float cy = cos(by.x);
  float sy = sin(by.x);
  float cp = cos(by.y);
  float sp = sin(by.y);
  vec3 a = vec3(cy * v.x + sy * v.z, v.y, -sy * v.x + cy * v.z);
  return vec3(a.x, cp * a.y - sp * a.z, sp * a.y + cp * a.z);
}

void main() {
  vec3 n0 = normalize(aNor + 0.0001);

  float surface = 1.0 - step(0.5, aKind);
  float isEye = step(0.5, aKind) * (1.0 - step(1.5, aKind));
  float isRing = step(1.5, aKind) * (1.0 - step(2.5, aKind));
  float isTube = step(2.5, aKind) * (1.0 - step(3.5, aKind));
  float isHand = step(3.5, aKind);
  float isLimb = isTube + isHand;

  float hy = aPos.y - CHIN;                    // height above the chin
  float head = smoothstep(0.08, 0.26, hy);     // 1 on the head, 0 on the body
  float front = smoothstep(0.0, 0.6, n0.z);    // 1 on the side that faces out
  float around = atan(aPos.x, aPos.z);         // angle about the spine

  float glow = 0.0;
  float lift = 0.0;

  glow += uListen * head * front * 0.16;

  float reach = distance(aPos, vec3(0.0, CHIN + 0.5, 0.35));
  float ring = exp(-pow((reach - uRipple.x * 1.7) * 8.0, 2.0)) * exp(-uRipple.x * 2.2) * uRipple.y;
  glow += ring * 0.8;
  lift += ring * 0.05;

  float band = floor(hy * 10.0);
  float speed = (hash(band) - 0.5) * 5.0;
  float streak = pow(0.5 + 0.5 * sin(around * 2.0 + uTime * speed + hash(band + 7.0) * 6.283), 5.0);
  float climb = pow(0.5 + 0.5 * sin(aPos.y * 7.0 - uTime * 4.5), 10.0);
  glow += uThink * mix(climb * 0.55, streak * 1.1, head);
  lift += uThink * head * streak * 0.035 * (0.5 + aSeed.z);

  float lat = smoothstep(0.9, 1.0, abs(sin(hy * 22.0)));
  float lon = smoothstep(0.9, 1.0, abs(sin(around * 4.0 + uTime * 0.5)));
  glow += uGrid * max(lat, lon) * mix(0.35, 1.0, head) * 0.9;

  float row = floor(aPos.y * 14.0);
  float inked = step(fract(aPos.y * 14.0), 0.3) * step(0.12, hash(row + 3.0));
  float belowChin = CHIN - aPos.y;
  float pageHalf = max(
    0.4 * smoothstep(0.1, -0.05, belowChin),
    clamp(0.16 + (belowChin - 0.1) * 1.9, 0.2, 1.0)
  );
  float across = mix(aPos.x / (pageHalf * 1.8), around / 3.7, head) + 0.5;
  float text = inked * step(0.0, across) * step(across, 0.7 + 0.3 * hash(row));
  float page = mix(front, smoothstep(-0.45, 0.0, n0.z), head);
  float pass = min(fract(uTime * 0.28) / 0.6, 1.0);
  float beamY = 1.15 - pass * 2.4;
  float beam = exp(-pow((aPos.y - beamY) * 14.0, 2.0));
  float ink = mix(0.62, 0.34, head);
  glow += uRows * page * (text * smoothstep(beamY, beamY + 0.05, aPos.y) * ink + beam * 0.5);

  float cell = aPos.x * 8.0 + 0.5;
  float level = -1.0 + (0.45 + 0.55 * (0.5 + 0.5 * sin(uTime * 1.6 + hash(floor(cell)) * 6.283))) * 2.0;
  float inColumn = step(0.18, fract(cell));
  float cap = exp(-pow((aPos.y - level) * 18.0, 2.0));
  glow += uBars * front * inColumn * (step(aPos.y, level) * 0.4 + cap * 0.9);

  float heard = distance(vec3(abs(aPos.x), aPos.yz), vec3(0.34, CHIN + 0.5, 0.0));
  float spread = pow(0.5 + 0.5 * sin(heard * 26.0 - uTime * 6.0), 4.0) * exp(-heard * 0.9);
  float entry = exp(-heard * heard * 40.0);
  glow += uVoice * (spread * (1.1 + uLevel * 1.5) + entry * (0.4 + uLevel * 0.9));
  lift += uVoice * spread * uLevel * 0.08;

  float blinkAt = fract(uTime * 0.23);
  float shut = smoothstep(0.0, 0.03, blinkAt) * (1.0 - smoothstep(0.03, 0.09, blinkAt));
  float open = uEyes * (1.0 - 0.93 * shut);
  float stop = floor(fract(uTime * 0.42) * 5.0) / 4.0;
  float gaze = (stop - 0.5) * 0.05 * uEyes;
  vec3 home = aPos;
  if (isEye > 0.5) {
    home.y = EYE.y + (home.y - EYE.y) * open;
    home.x += gaze;
  }
  float eyeSide = sign(aPos.x - gaze + 0.0001);
  vec2 fromEye = vec2(abs(aPos.x - gaze) - EYE.x, aPos.y - EYE.y);
  vec2 eyeSq = EYE_HALF * EYE_HALF;
  float halo = exp(-(fromEye.x * fromEye.x / (3.2 * eyeSq.x) + fromEye.y * fromEye.y / (10.0 * eyeSq.y)));
  float drawn = open * exp(-(fromEye.x * fromEye.x / (2.0 * eyeSq.x) + fromEye.y * fromEye.y / (4.4 * eyeSq.y))) * front * head * surface;
  float lineX = clamp(fromEye.x, -EYE_HALF.x * 0.8, EYE_HALF.x * 0.8);
  float outer = smoothstep(EYE.x - 1.7 * EYE_HALF.x, EYE.x - 0.9 * EYE_HALF.x, abs(aPos.x - gaze));
  float bridge = exp(-(aPos.x * aPos.x / (0.5 * EYE.x * EYE.x) + fromEye.y * fromEye.y / (14.0 * eyeSq.y)));
  home.x += eyeSide * (lineX - fromEye.x) * drawn * 0.55 * outer;
  home.y -= fromEye.y * drawn * 0.55 * outer;
  glow += drawn * 0.7 + open * (halo * 0.45 + bridge * 0.22) * front * head * surface;
  lift -= open * halo * outer * front * head * 0.03;
  vec2 inEye = vec2(abs(aPos.x) - EYE.x, aPos.y - EYE.y) / EYE_HALF;
  float core = exp(-(inEye.x * inEye.x * 1.1 + inEye.y * inEye.y * 2.6));

  float spoken = step(0.0, uMouth.x);
  float babble = abs(sin(uTime * 7.0) * sin(uTime * 2.3 + 1.0)) * (0.6 + 0.4 * sin(uTime * 13.0));
  float mouthHalf = mix(0.21, 0.085 * mix(1.0, uMouth.y, 0.35), spoken);
  float mouthX = aPos.x / mouthHalf;
  float lips = max(0.0, 1.0 - abs(mouthX));
  float waveform = (0.01 + 0.075 * babble * abs(sin(aPos.x * 46.0 + uTime * 9.0))) * lips;
  float slit = (0.005 + 0.024 * max(uMouth.x, 0.0)) * max(0.0, 1.0 - mouthX * mouthX);
  float wave = mix(waveform, slit, spoken);
  float mouthY = abs(aPos.y - (CHIN + 0.3));
  glow += uSpeak * step(mouthY, wave) * front * surface * mix(1.3, 0.6, spoken);

  float slice = floor(aPos.y * 16.0);
  float beat = floor(uTime * 7.0);
  float slip = (hash(slice + beat * 1.7) - 0.5) * step(0.72, hash(slice * 3.1 + beat));
  home.x += uGlitch * slip * 0.22 * surface;
  glow += uGlitch * abs(slip) * 0.9;

  home *= 1.0 + uSleep * 0.012 * sin(uTime * 1.2);

  float leaving = uShed * step(aSeed.x, 0.32) * head * surface * smoothstep(0.1, 0.3, abs(aPos.x));
  float trip = fract(uTime * 0.25 + aSeed.y);
  home += leaving * 0.9 * vec3(
    sign(aPos.x) * trip * (0.5 + aSeed.z),
    trip * trip * 0.35 + (aSeed.z - 0.5) * trip * 0.3,
    (aSeed.x - 0.16) * trip
  );
  glow += leaving * (1.0 - trip) * 0.6;
  float fade = 1.0 - leaving * trip;

  float isDisc = step(0.5, uHaloStyle) * step(uHaloStyle, 1.5);
  float isComet = step(1.5, uHaloStyle) * step(uHaloStyle, 2.5);
  float isCrown = step(2.5, uHaloStyle);
  float ringTip = 0.22 - 0.02 * isDisc - 0.14 * isCrown;
  float ringSwing = uTime * (0.45 - 0.15 * isDisc - 0.2 * isComet - 0.15 * isCrown);
  vec3 ringAxis = vec3(sin(ringTip) * cos(ringSwing), cos(ringTip), sin(ringTip) * sin(ringSwing));
  vec3 ringU = normalize(cross(vec3(0.0, 1.0, 0.0), ringAxis));
  vec3 ringV = cross(ringAxis, ringU);
  vec3 ringC = vec3(0.0, CHIN + 1.17 + 0.04 * isDisc + 0.03 * isCrown + 0.015 * sin(uTime * 0.9), 0.0);
  float ringR = uHalo * (0.42 + 0.08 * isDisc - 0.15 * isCrown);
  float ringHalf = 0.016 + 0.08 * isDisc - 0.004 * isCrown;   // half the band's width
  float cometSpeed = 0.32;

  vec3 fromRing = aPos - ringC;
  float off = dot(fromRing, ringAxis);
  vec3 inPlane = fromRing - off * ringAxis;
  float gap = max(abs(length(inPlane) - ringR) - ringHalf, 0.0);
  float shine = exp(-(gap * gap + off * off) / 0.03);
  float castTail = pow(fract(atan(dot(inPlane, ringV), dot(inPlane, ringU)) / 6.283 - uTime * cometSpeed), 2.5);
  glow += uHalo * surface * shine * mix(0.45, 1.3 * castTail, isComet);

  float trail = 0.0;
  if (isRing > 0.5) {
    float angle = aSeed.x * 6.283;
    float across = aSeed.y * 2.0 - 1.0;              // -1 inner edge, 1 outer
    float run = fract(aSeed.x - uTime * cometSpeed);
    float tail = pow(run, 2.5);
    float width = ringHalf * mix(1.0, (0.25 + 1.5 * tail) * sqrt(smoothstep(1.0, 0.965, run)), isComet);
    float radius = ringR + uHalo * across * width;
    home = ringC
      + radius * (cos(angle) * ringU + sin(angle) * ringV)
      + ringAxis * (aSeed.z - 0.5) * 0.008;

    float body = 1.0 - across * across;
    float band = body * (0.7 + 0.2 * sin(angle - uTime * 1.1));
    float groove = smoothstep(-0.2, 0.3, sin(across * 11.0 + 1.0));
    float disc = (0.05 + 0.17 * groove) * (1.0 - 0.45 * aSeed.y) * smoothstep(1.0, 0.8, abs(across));
    float comet = body * (0.04 + 1.5 * tail);
    float crown = body * (0.8 + 0.15 * sin(uTime * 1.6));
    trail = uHalo * mix(mix(mix(band, disc, isDisc), comet, isComet), crown, isCrown);

    vec2 inHead = vec2(home.x / 0.48, (home.y - CHIN - 0.52) / 0.56);
    float hidden = smoothstep(0.02, -0.06, home.z) * smoothstep(1.0, 0.86, dot(inHead, inHead));
    trail *= (1.0 - hidden) * mix(0.55, 1.0, smoothstep(-0.3, 0.2, home.z));
  }

  float side = aArm.z;
  float sx = 1.0 - 2.0 * side;
  vec4 armA = mix(uArmA0, uArmA1, side);
  vec4 armB = mix(uArmB0, uArmB1, side);
  vec4 armC = mix(uArmC0, uArmC1, side);
  vec4 armR = mix(uRect0, uRect1, side);
  vec2 shoulder = turn(vec3(sx * 0.8, CHIN - 0.66, 0.0), uBody).xy;
  vec2 restHand = shoulder + vec2(sx * 0.12, -1.1);
  vec2 hand = mix(restHand, armA.xy, armA.z);
  vec2 limb = hand - shoulder;
  float reachLen = max(length(limb), 0.0001);
  vec2 outward = vec2(-limb.y, limb.x) / reachLen * sx;
  vec2 elbow = (shoulder + hand) * 0.5 + outward * mix(0.06, armA.w, armA.z) * reachLen;
  float along = aArm.x;
  vec2 spine = mix(mix(shoulder, elbow, along), mix(elbow, hand, along), along);
  vec2 heading = normalize(mix(elbow - shoulder, hand - elbow, along) + 0.00001);
  vec2 sideways = vec2(-heading.y, heading.x);
  float phi = aArm.y * 6.283;
  float girth = mix(0.075, 0.05, along);
  vec3 tubeP = vec3(spine + sideways * cos(phi) * girth, 0.05 + sin(phi) * girth);
  vec3 tubeN = vec3(sideways * cos(phi), sin(phi));

  vec3 knotDir = normalize(aSeed - 0.5 + 0.0001);
  vec3 knot = knotDir * 0.05 * pow(aArm.y, 0.33);
  vec2 handP = hand + knot.xy;
  float dusty = step(0.45, aSeed.x) * armC.x;
  float lineW = smoothstep(along * 0.5, along * 0.5 + 0.5, armB.z) * (1.0 - dusty);
  vec2 run = armB.xy - hand;
  vec2 runN = vec2(-run.y, run.x) / max(length(run), 0.0001);
  float glowGrain = step(aSeed.z, 0.25);
  vec2 lineP = hand + run * along + runN * (aArm.y - 0.5) * uPx * mix(2.2, 16.0, glowGrain);
  float ringW = smoothstep(along * 0.6, along * 0.6 + 0.4, armB.w);
  vec2 ringP = roundRect(along + 0.01 * sin(uTime * 0.6), armR, 10.0 * uPx)
    + (vec2(aArm.y, aSeed.z) - 0.5) * uPx * 4.0;
  float age = fract(uTime * 1.3 + aSeed.y * 5.0);
  vec2 puff = (vec2(aSeed.z, aArm.y) - 0.5) * 2.0;
  vec2 dustP = hand + (puff * 14.0 + vec2(-22.0, 12.0) * age) * age * uPx;
  vec2 extP = mix(mix(handP, lineP, lineW), ringP, ringW);
  extP = mix(extP, dustP, dusty);

  vec3 drift = vec3(
    sin(uTime * (0.5 + aSeed.x) + aSeed.y * 6.283),
    cos(uTime * (0.4 + aSeed.y) + aSeed.z * 6.283),
    sin(uTime * (0.45 + aSeed.z) + aSeed.x * 6.283)
  );
  vec3 p = home + (drift * 0.007 + n0 * lift) * surface;

  float bend = smoothstep(-0.05, 0.3, hy);
  vec3 pivot = vec3(0.0, CHIN + 0.02, 0.0);
  p = turn(p - pivot, uHead * bend);
  vec3 n = turn(n0, uHead * bend);
  float cr = cos(uRoll * bend);
  float sr = sin(uRoll * bend);
  p = vec3(cr * p.x - sr * p.y, sr * p.x + cr * p.y, p.z) + pivot;
  n = vec3(cr * n.x - sr * n.y, sr * n.x + cr * n.y, n.z);
  p = turn(p, uBody);
  n = turn(n, uBody);

  vec3 limbP = mix(tubeP + vec3(drift.xy * 0.004, 0.0), vec3(extP, knot.z * (1.0 - max(lineW, ringW))), isHand) + aPos;
  p = mix(p, limbP, isLimb);
  n = mix(n, mix(tubeN, knotDir, isHand), isLimb);

  const float FILLET_X = 0.4;
  const float FILLET_Y = 0.26;
  const float BUST_HALF = 1.1;
  float filletU = clamp(1.0 - (p.y - HUG_CUT) / FILLET_Y, 0.0, 1.0);
  float flare = FILLET_X * (1.0 - sqrt(1.0 - filletU * filletU));
  p.x *= 1.0 + flare / BUST_HALF * surface * (1.0 - isLimb) * uHugOn.x;

  float persp = CAMERA / (CAMERA - p.z);
  vec2 screen = p.xy * persp;

  float hugPick = fract(aSeed.x * 17.3 + aSeed.y * 5.1);
  float hugGrain = surface * max(step(aPos.y, HUG_CUT - HUG_SINK), step(hugPick, 0.26));
  vec2 hugMid = vec2(uHug.x + uHug.z, uHug.y + uHug.w) * 0.5;
  vec2 hugHalf = max(vec2(uHug.z - uHug.x, uHug.y - uHug.w) * 0.5, vec2(0.0001));
  float hugK = min(uHugFlow.z, min(hugHalf.x, hugHalf.y));
  float hugPer = 4.0 * (hugHalf.x - hugK) + 4.0 * (hugHalf.y - hugK) + 6.2832 * hugK;
  float hugTop = ((hugHalf.y - hugK) + 1.5708 * hugK + (hugHalf.x - hugK)) / hugPer;
  float hugTurn = fract(aSeed.y * 3.7 + aSeed.z);
  float hugGo = clamp(uHugOn.x * 1.6 - hugTurn * 0.6, 0.0, 1.0);
  float hugSide = mix(-1.0, 1.0, step(0.0, aPos.x));
  float hugFrom = clamp(abs(aPos.x) / (hugPer * 0.5), 0.0, 1.0);
  float hugTo = fract(abs(aSeed.x - 0.5) * 2.0 + uHugFlow.y * 0.016);
  float hugFar = mix(hugFrom, hugTo, smoothstep(0.25, 1.0, hugGo));
  float hugW = hugGrain * smoothstep(0.0, 0.3, hugGo);
  float hugSoft = step(aSeed.z, 0.4);
  vec2 hugJit = vec2(sin(aSeed.y * 91.7), cos(aSeed.y * 57.3)) * fract(aSeed.z * 7.31);
  vec2 hugP = roundRect(hugTop + hugSide * hugFar * 0.5, uHug, uHugFlow.z);
  vec2 hugQ = (hugP - hugMid) / hugHalf;
  float hugUpright = step(abs(hugQ.y), abs(hugQ.x));
  vec2 hugIn = -mix(vec2(0.0, sign(hugQ.y)), vec2(sign(hugQ.x), 0.0), hugUpright);
  hugIn *= mix(1.0, 0.0, (1.0 - hugUpright) * step(0.0, hugQ.y));
  float hugDeep = fract(aSeed.z * 23.7);
  hugDeep *= hugDeep;
  hugP += (hugJit * mix(1.4, mix(3.5, 7.0, uHugFlow.x), hugSoft) + drift.xy * 1.2 * uHugFlow.x
    + hugIn * hugSoft * hugDeep * mix(16.0, 24.0, uHugFlow.x)) * uPx;
  float scanW = uHugOn.y * step(0.84, aSeed.z);
  float scanWake = step(aSeed.y, 0.45) * fract(aSeed.y * 13.7);
  vec2 scanP = vec2(mix(uHug.x, uHug.z, fract(aSeed.x * 3.0 + aSeed.y)), uHugOn.z)
    + vec2(0.0, (hugJit.y * 1.2 + scanWake * 30.0) * uPx);
  hugP = mix(hugP, scanP, scanW);
  screen = mix(screen, hugP, hugW);

  vec2 away = screen - uPointer.xy;
  float near = exp(-dot(away, away) * 14.0) * uPointer.z * (1.0 - isLimb);
  screen += normalize(away + 0.0001) * near * 0.09;

  gl_Position = vec4(uCenter + screen * uScale, 0.0, 1.0);

  vec3 toCamera = normalize(vec3(-p.xy, CAMERA - p.z));
  float facing = dot(n, toCamera);
  float rim = pow(1.0 - clamp(abs(facing), 0.0, 1.0), 2.4);
  float key = max(dot(n, normalize(vec3(-0.5, 0.8, 0.55))), 0.0);
  float bounce = max(dot(n, normalize(vec3(0.0, -0.85, 0.5))), 0.0);
  float light = 0.07 + 0.45 * key * key + 1.1 * rim + 0.7 * pow(bounce, 3.0);
  light *= 1.0 - 0.3 * max(max(uGrid, uRows), max(uBars, max(uThink, max(uVoice, uEyes))));
  light += glow + near * 0.45;
  light = mix(light, 0.8 * open * core, isEye);
  light *= mix(1.0, 0.3 + 0.14 * sin(uTime * 1.2), uSleep);
  light *= fade;
  light *= mix(0.1, 1.0, smoothstep(-0.2, 0.15, facing));
  float hemY = mix(aPos.y, mix(tubeP.y, hand.y, isHand), isLimb);
  float hem = smoothstep(-1.0, -0.3, hemY);
  hem = mix(hem, smoothstep(-0.92, -0.62, hemY), uRows);
  float heldDepth = (HUG_CUT - p.y) / HUG_SINK;
  float heldOval = length(vec2(p.x / (BUST_HALF + FILLET_X), max(heldDepth, 0.0)));
  float heldHem = mix(mix(0.6, 1.0, smoothstep(HUG_CUT, HUG_CUT + 0.3, hemY)),
    0.6 * (1.0 - smoothstep(0.15, 1.0, heldOval)), step(0.0, heldDepth));
  hem = mix(hem, max(hem * step(heldDepth, 0.0), heldHem), uHugOn.x * surface);
  float reaching = smoothstep(0.0, 0.25, armA.z);
  light *= mix(hem, mix(hem, 1.0, armA.z) * reaching, isLimb);
  light *= 0.85 + 0.15 * sin(uTime * 1.3 + aSeed.x * 40.0);
  light = mix(light, trail, isRing);
  light *= mix(uDensity, 1.0, isHand);
  float lineLight = mix(0.85, 0.16, glowGrain);
  float ringLight = 0.42 + 0.2 * sin(uTime * 2.2 + along * 18.0);
  float handLight = mix(light * 0.22, mix(lineLight, ringLight, ringW), max(lineW, ringW));
  handLight = mix(handLight, (1.0 - age) * 0.75, dusty);
  light = mix(light, handLight, isHand);

  float hugDense = clamp(hugPer / uPx / 2400.0, 0.3, 1.8) * uHugGain;
  float hugLight = (0.3 + 0.18 * uHugFlow.x * sin(hugFar * 16.0 - uHugFlow.y * 2.2)) * mix(1.0, 0.3 * (1.0 - hugDeep), hugSoft) * hugDense;
  hugLight *= mix(1.0, smoothstep(0.0, 0.05, hugTo) * smoothstep(1.0, 0.95, hugTo), uHugFlow.x);
  hugLight = mix(0.5, hugLight, smoothstep(0.5, 1.0, hugGo));
  hugLight = mix(hugLight, mix(0.5, 0.16 * (1.0 - scanWake), step(0.001, scanWake)), scanW);
  float hugUnder = (1.0 - hugUpright) * step(0.0, hugQ.y)
    * smoothstep(BUST_HALF + FILLET_X + 0.1, BUST_HALF - 0.1, abs(hugP.x)) * (1.0 - scanW);
  hugLight *= 1.0 - 0.85 * hugUnder;
  light = mix(light, hugLight, hugW);

  float inside = step(uOcc.x, screen.x) * step(screen.x, uOcc.z) * step(uOcc.w, screen.y) * step(screen.y, uOcc.y);
  vec4 core4 = uOcc + vec4(uOccOn.y, -uOccOn.y, -uOccOn.y, uOccOn.y);
  float deep = step(core4.x, screen.x) * step(screen.x, core4.z) * step(core4.w, screen.y) * step(screen.y, core4.y);
  light *= 1.0 - mix(inside * uOccOn.x * (1.0 - hugW), deep * armC.z, isLimb);

  vColor = mix(vec3(1.0), vec3(1.0, 0.72, 0.44), armC.y * isHand);

  float bodySize = max(1.0, uSize * (0.8 + 0.7 * light) * persp * (0.75 + 0.5 * aSeed.y) * (1.0 + isRing * (1.0 + 3.0 * isDisc)));
  float fxSize = uDpr * (1.0 + 0.8 * aSeed.y);
  gl_PointSize = mix(bodySize, max(bodySize, fxSize), isHand * max(max(lineW, ringW), dusty));
  gl_PointSize = mix(gl_PointSize, fxSize, hugW);
  vAlpha = clamp(light, 0.0, 1.0);
}
`,Tn=`
precision mediump float;
varying float vAlpha;
varying vec3 vColor;

void main() {
  float d = length(gl_PointCoord - 0.5);
  float a = smoothstep(0.5, 0.25, d) * vAlpha;
  gl_FragColor = vec4(vColor * a, a);
}
`,Rt={listening:"uListen",thinking:"uThink",research:"uGrid",review:"uRows",analyse:"uBars",voice:"uVoice",reading:"uEyes",halo:"uHalo",speaking:"uSpeak",error:"uGlitch",asleep:"uSleep",streaming:"uShed"},Ct={listening:{yaw:0,pitch:.16,roll:0,follow:.5},thinking:{yaw:.34,pitch:-.16,roll:0,follow:.15},voice:{yaw:0,pitch:.05,roll:.12,follow:.2},reading:{yaw:0,pitch:.1,roll:0,follow:.45},halo:{yaw:0,pitch:-.06,roll:0,follow:.6},error:{yaw:0,pitch:.04,roll:-.1,follow:.3},asleep:{yaw:0,pitch:.34,roll:.1,follow:0},streaming:{yaw:.25,pitch:-.04,roll:0,follow:.3}},Mt={yaw:0,pitch:0,roll:0,follow:1};function Ht(t,a,o){const c=t.createShader(a);return c?(t.shaderSource(c,o),t.compileShader(c),t.getShaderParameter(c,t.COMPILE_STATUS)?c:null):null}const We=(t,a,o)=>Math.min(o,Math.max(a,t));function Rn(t,{reduced:a,pointer:o,level:c,rig:h,mouth:y,density:g}){const l=t.getContext("webgl",{alpha:!0,antialias:!1,premultipliedAlpha:!0});if(!l)return null;const S=Ht(l,l.VERTEX_SHADER,An),R=Ht(l,l.FRAGMENT_SHADER,Tn),w=l.createProgram();if(!S||!R||!w||(l.attachShader(w,S),l.attachShader(w,R),l.linkProgram(w),!l.getProgramParameter(w,l.LINK_STATUS)))return null;l.useProgram(w);const x=g??(window.innerWidth<640?3e4:7e4),P=2400,p=18e3,d=3600,M=5e3,k=2*(d+M),j=x+P+p+k,H=x+P+p,Y=Sn(x),J=kn(P),F={pos:new Float32Array(j*3),nor:new Float32Array(j*3)};F.pos.set(Y.pos),F.pos.set(J.pos,x*3),F.nor.set(Y.nor),F.nor.set(J.nor,x*3);for(let i=x+P;i<H;i++)F.pos[i*3+1]=tt+.86,F.nor[i*3+1]=1;const Q=new Float32Array(j);Q.fill(1,x,x+P),Q.fill(2,x+P,H);const ae=new Float32Array(j*3);for(let i=0;i<2;i++){const E=H+i*(d+M);for(let _=0;_<d+M;_++){const T=E+_,q=_>=d;Q[T]=q?4:3,ae[T*3]=q?(_-d+Math.random())/M:Math.random(),ae[T*3+1]=Math.random(),ae[T*3+2]=i;const C=Math.random()*Math.PI*2;F.nor[T*3]=Math.cos(C),F.nor[T*3+1]=Math.sin(C)}}const I=new Float32Array(j*3),$=new Float32Array(j*3),ie=new Float32Array(j*3),m=new Float32Array(j),b=new Float32Array(j*3);for(let i=0;i<j;i++){m[i]=14+Math.random()*26;for(let E=0;E<3;E++)b[i*3+E]=Math.random()}if($.set(F.nor),a)I.set(F.pos);else for(let i=0;i<j*3;i++)I[i]=(Math.random()-.5)*6;const A=(i,E,_,T=3)=>{const q=l.createBuffer(),C=l.getAttribLocation(w,i);return l.bindBuffer(l.ARRAY_BUFFER,q),l.bufferData(l.ARRAY_BUFFER,E,_),l.enableVertexAttribArray(C),l.vertexAttribPointer(C,T,l.FLOAT,!1,0,0),q},V=A("aPos",I,l.DYNAMIC_DRAW);A("aNor",$,l.STATIC_DRAW),A("aSeed",b,l.STATIC_DRAW),A("aKind",Q,l.STATIC_DRAW,1),A("aArm",ae,l.STATIC_DRAW);const L=i=>l.getUniformLocation(w,i),Te=L("uCenter"),be=L("uScale"),Oe=L("uSize"),U=L("uTime"),Ke=L("uBody"),Xe=L("uHead"),ve=L("uRoll"),ye=L("uPointer"),nt=L("uRipple"),pe=L("uLevel"),at=L("uMouth"),Z=L("uHaloStyle"),K=["uArmA0","uArmA1","uArmB0","uArmB1","uArmC0","uArmC1","uRect0","uRect1"].map(L),xe=L("uOcc"),oe=L("uOccOn"),Se=L("uHug"),$e=L("uHugOn"),le=L("uHugFlow");let Re=0;const ce=L("uHugGain"),Ie=L("uPx"),ee=L("uDpr"),st=L("uDensity"),Ce=Object.keys(Rt),ft=Ce.map(i=>L(Rt[i])),Ue=Ce.map(()=>0);l.disable(l.DEPTH_TEST),l.enable(l.BLEND),l.blendFunc(l.ONE,l.ONE_MINUS_SRC_ALPHA),l.clearColor(0,0,0,0);let De="idle",D={width:0,height:0,cx:0,cy:0,unit:100},ke=1,Me=0,He=0,qe=0,re=0,te=1,ne=0,Pe=0,Je=0,Ve=0,me=0,Qe=100,rt=0,Be=0;const pt=i=>{const E=Math.exp(-i*7),_=F.pos;for(let ue=0;ue<j;ue++){const Ne=m[ue]*i;for(let ge=ue*3,_e=ge+3;ge<_e;ge++){const ot=(ie[ge]+(_[ge]-I[ge])*Ne)*E;ie[ge]=ot,I[ge]+=ot*i}}const T=Math.min(1,i*2.6);Ce.forEach((ue,Ne)=>{Ue[Ne]+=((De===ue?1:0)-Ue[Ne])*T});const q=Ct[De]??Mt;He+=(q.yaw-He)*T,qe+=(q.pitch-qe)*T,re+=(q.roll-re)*T,te+=(q.follow-te)*T;const C=De==="voice"?We(c.current,0,1):0;Be+=(C-Be)*Math.min(1,i*(C>Be?20:6));const{x:G,y:X,on:B}=o.current,fe=t.getBoundingClientRect(),W=(G-fe.left-D.cx)/D.unit,Le=-(X-fe.top-D.cy)/D.unit;if(me+=((B?1:0)-me)*Math.min(1,i*5),B){const ue=Math.min(1,i*12);Je+=(W-Je)*ue,Ve+=(Le-Ve)*ue}const ze=Math.min(1,i*3);ne+=((B?We(W/3.5,-1,1):0)-ne)*ze,Pe+=((B?We(-Le/3,-1,1):0)-Pe)*ze,Qe+=i},mt=()=>{const i=h==null?void 0:h.current;i&&(D.cx=i.x,D.cy=i.y,D.unit=Math.max(1,i.u));const{width:E,height:_,cx:T,cy:q,unit:C}=D;l.uniform2f(Te,T/E*2-1,1-q/_*2),l.uniform2f(be,C*2/E,C*2/_),l.uniform1f(Oe,Math.max(1,C*.0052)*ke),l.uniform1f(Ie,1/C),l.uniform1f(ee,ke),l.uniform1f(st,We((C/150)**.9,.16,1));const G=B=>(B-T)/C,X=B=>-(B-q)/C;if(!i){for(const B of K)l.uniform4f(B,0,0,0,0);l.uniform2f(oe,0,0),l.uniform3f($e,0,0,0),l.uniform3f(le,0,0,14/C);return}["r","l"].forEach((B,fe)=>{const W=Le=>i[B+Le]??0;l.uniform4f(K[fe],G(W("Hx")),X(W("Hy")),W("Reach"),W("Bend")),l.uniform4f(K[2+fe],G(W("Ex")),X(W("Ey")),W("Line"),W("Ring")),l.uniform4f(K[4+fe],W("Dust"),W("Warm"),W("Occlude"),0),l.uniform4f(K[6+fe],G(W("RectL")),X(W("RectT")),G(W("RectR")),X(W("RectB")))}),l.uniform4f(xe,G(i.occL),X(i.occT),G(i.occR),X(i.occB)),l.uniform2f(oe,i.occOn,i.occInset/C),l.uniform4f(Se,G(i.hugL),X(i.hugT),G(i.hugR),X(i.hugB)),l.uniform3f($e,i.hug,i.hugScan,X(i.hugScanY)),l.uniform3f(le,i.hugFlow??0,Re,(i.hugRad??14)/C),l.uniform1f(ce,En)},e=()=>{if(!D.width)return;l.clear(l.COLOR_BUFFER_BIT),mt(),l.uniform1f(U,Me);const i=h==null?void 0:h.current;l.uniform2f(Xe,He+ne*.5*te+((i==null?void 0:i.yaw)??0),qe+Pe*.24*te+((i==null?void 0:i.pitch)??0)),l.uniform2f(Ke,ne*.12*te+Math.sin(Me*.4)*.05,Pe*.05*te+Math.sin(Me*.31)*.02),l.uniform1f(ve,re+((i==null?void 0:i.roll)??0)),l.uniform1f(pe,Be);const E=y==null?void 0:y.current;l.uniform2f(at,E?We(E.open,0,1):-1,E?E.wide:1),l.uniform3f(ye,Je,Ve,me),l.uniform2f(nt,Qe,rt),ft.forEach((_,T)=>l.uniform1f(_,Ue[T])),l.bindBuffer(l.ARRAY_BUFFER,V),l.bufferSubData(l.ARRAY_BUFFER,0,I),l.drawArrays(l.POINTS,0,j)};let s=0,r=0;const f=i=>{var _;const E=Math.min(.033,(i-r)/1e3);r=i,Me+=E,Re+=E*We(((_=h==null?void 0:h.current)==null?void 0:_.hugFlow)??0,0,1),pt(E),e(),s=requestAnimationFrame(f)},v=()=>{s||a||(r=performance.now(),s=requestAnimationFrame(f))},N=()=>{cancelAnimationFrame(s),s=0},O=new IntersectionObserver(([i])=>i.isIntersecting?v():N());return O.observe(t),{setState(i){if(De=i,!a)return;Ce.forEach((_,T)=>Ue[T]=i===_?1:0);const E=Ct[i]??Mt;He=E.yaw,qe=E.pitch,re=E.roll,e()},setHaloStyle(i){l.uniform1f(Z,i),a&&e()},ripple(i){a||(Qe=0,rt=i)},refresh(){e()},pulse(){if(a)return;const i=F.nor;for(let E=0;E<j;E++){const _=.5+Math.random()*1.1;for(let T=E*3,q=T+3;T<q;T++)ie[T]+=i[T]*_}},setFrame(i,E,_,T,q){ke=Math.min(window.devicePixelRatio||1,2);const C=Math.max(1,Math.round(i*ke)),G=Math.max(1,Math.round(E*ke));(t.width!==C||t.height!==G)&&(t.width=C,t.height=G,l.viewport(0,0,C,G)),D={width:i,height:E,cx:_,cy:T,unit:q},a&&e()},destroy(){N(),O.disconnect()}}}const an="(prefers-reduced-motion: reduce)";function Cn(t){const a=window.matchMedia(an);return a.addEventListener("change",t),()=>a.removeEventListener("change",t)}function Mn(){return u.useSyncExternalStore(Cn,()=>window.matchMedia(an).matches,()=>!1)}const Hn=2.25;function Pn({state:t="idle",level:a,levelRef:o,followCursor:c=!0,className:h,density:y}){const g=u.useRef(null),l=u.useRef(null),S=u.useRef(null),R=u.useRef({x:0,y:0,on:!1}),w=u.useRef(0),x=Mn();u.useEffect(()=>{const p=g.current,d=l.current;if(!p||!d)return;const M=Rn(p,{reduced:x,pointer:R,level:w,density:y});if(!M)return;S.current=M,M.setState(t);const k=()=>{const H=p.getBoundingClientRect(),Y=d.getBoundingClientRect();!H.width||!H.height||M.setFrame(H.width,H.height,Y.left-H.left+Y.width/2,Y.top-H.top+Y.height/2,Y.height/Hn)},j=new ResizeObserver(k);return j.observe(p),j.observe(d),k(),()=>{j.disconnect(),M.destroy(),S.current=null}},[x,y]),u.useEffect(()=>{var p;(p=S.current)==null||p.setState(t)},[t,x]),u.useEffect(()=>{if(t!=="voice"){w.current=0;return}if(o){let k=0;const j=()=>{w.current=Math.max(0,Math.min(1,o.current||0)),k=requestAnimationFrame(j)};return k=requestAnimationFrame(j),()=>cancelAnimationFrame(k)}if(a!==void 0){w.current=a;return}let p=0;const d=performance.now(),M=k=>{const j=(k-d)/1e3,H=Math.max(0,Math.sin(j*1.3))**.4,Y=.5+.5*Math.sin(j*17+Math.sin(j*5.3)*2);w.current=.12+.55*H*Y,p=requestAnimationFrame(M)};return p=requestAnimationFrame(M),()=>cancelAnimationFrame(p)},[t,a,o]);const P=c&&t==="idle";return u.useEffect(()=>{P||(R.current={...R.current,on:!1})},[P]),n.jsx("div",{className:`overflow-hidden bg-black ${h??"relative h-[560px] w-full"}`,onPointerMove:p=>{p.pointerType!=="touch"&&(R.current={x:p.clientX,y:p.clientY,on:P})},onPointerLeave:()=>{R.current={...R.current,on:!1}},children:n.jsxs("div",{className:"relative h-full w-full",children:[n.jsx("canvas",{ref:g,"aria-hidden":!0,className:"pointer-events-none absolute inset-0 h-full w-full"}),n.jsx("div",{className:"absolute inset-0 grid place-items-center",children:n.jsx("div",{ref:l,className:"h-[80%] w-full"})})]})})}function Et(t){return t.replace(/\*\*|__|[`#>]/g,"").replace(/^\s*[-•*]\s+/gm,"").replace(/[ \t]+/g," ")}function Ln(t){return Et(t).replace(/https?:\/\/\S+/g,"").replace(/\s[—–]\s/g,", ").replace(/\s+/g," ").trim()}let ht=null;function zn(){if(ht)return ht;const t=800,a=new ArrayBuffer(44+t*2),o=new DataView(a),c=(h,y)=>{for(let g=0;g<y.length;g++)o.setUint8(h+g,y.charCodeAt(g))};return c(0,"RIFF"),o.setUint32(4,36+t*2,!0),c(8,"WAVE"),c(12,"fmt "),o.setUint32(16,16,!0),o.setUint16(20,1,!0),o.setUint16(22,1,!0),o.setUint32(24,8e3,!0),o.setUint32(28,16e3,!0),o.setUint16(32,2,!0),o.setUint16(34,16,!0),c(36,"data"),o.setUint32(40,t*2,!0),ht=URL.createObjectURL(new Blob([a],{type:"audio/wav"})),ht}class Nn{constructor(a){se(this,"ctx",null);se(this,"analyser",null);se(this,"element",null);se(this,"source",null);se(this,"queue",[]);se(this,"pending","");se(this,"spoken","");se(this,"playing",!1);se(this,"ended",!0);se(this,"gen",0);se(this,"frame",0);se(this,"sentences",0);se(this,"held","");se(this,"aborts",new Set);this.o=a}get busy(){return this.playing||this.queue.length>0}unlock(){try{const a=window.AudioContext||window.webkitAudioContext;if(!this.ctx&&a&&(this.ctx=new a,this.analyser=this.ctx.createAnalyser(),this.analyser.fftSize=512,this.analyser.connect(this.ctx.destination)),this.ctx&&this.ctx.state!=="running"&&this.ctx.resume().catch(()=>{}),this.ctx){const o=this.ctx.createBufferSource();o.buffer=this.ctx.createBuffer(1,1,22050),o.connect(this.ctx.destination),o.start(0)}}catch{}try{this.element||(this.element=new Audio),this.element.paused&&!this.playing&&(this.element.src=zn(),this.element.play().catch(()=>{}))}catch{}}begin(){this.stop(!0),this.ended=!1}push(a){this.pending+=a,this.cut(!1)}finish(){this.cut(!0),this.ended=!0,this.busy||this.idle()}say(a){this.begin(),this.push(a),this.finish()}stop(a=!0){var o,c;this.gen++,cancelAnimationFrame(this.frame);try{(o=this.source)==null||o.stop()}catch{}this.source=null,this.element&&!this.element.paused&&this.element.pause();try{(c=window.speechSynthesis)==null||c.cancel()}catch{}this.queue=[],this.pending="",this.held="",this.sentences=0,this.aborts.forEach(h=>h.abort()),this.aborts.clear(),this.spoken="",this.playing=!1,this.ended=!0,this.o.level.current=0,this.o.onCaption(null),a&&this.o.onSpeaking(!1)}idle(){this.o.level.current=0,this.o.onCaption(null),this.o.onSpeaking(!1)}cut(a){for(;;){const o=/([.!?…]+["'”’)\]]*)(\s+)|\n+/.exec(this.pending);if(!o)break;const c=o.index+(o[1]?o[1].length:0),h=this.pending.slice(0,c);if(o[1]==="."&&/\b(e\.g|i\.e|vs|Dr|Mr|Mrs|Ms|St|No|approx|etc)$/i.test(h)&&!/([.!?…]+["'”’)\]]*)(\s+)|\n+/.exec(this.pending.slice(o.index+o[0].length))&&!a)break;this.pending=this.pending.slice(o.index+o[0].length),this.gather(h)}if(this.pending.length>200){const o=Math.max(this.pending.lastIndexOf(", ",200),this.pending.lastIndexOf("; ",200));o>40&&(this.gather(this.pending.slice(0,o+1)),this.pending=this.pending.slice(o+2))}a&&(this.pending.trim()&&(this.held=(this.held+" "+this.pending).trim()),this.pending="",this.held&&(this.enqueue(this.held),this.held=""))}gather(a){if(a=a.replace(/^\s*[-•*]\s+/,"").replace(/^\s*\d+[.)]\s+/,""),!!a.trim()){if(this.sentences++,this.sentences===1){this.enqueue(a);return}this.held=(this.held+" "+a).trim(),(this.held.length>=140||!this.playing)&&(this.enqueue(this.held),this.held="")}}enqueue(a){const o=Et(a).replace(/\s+/g," ").trim(),c=Ln(a);o&&(this.queue.push({display:o,speech:c,sound:c&&/[a-z0-9]/i.test(c)?this.fetch(c):Promise.resolve(null)}),this.pump())}async fetch(a){if(!this.o.server||!this.o.speakUrl)return null;const o=this.gen,c=new AbortController;this.aborts.add(c);try{const h=await fetch(this.o.speakUrl,{signal:c.signal,method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-CSRF-TOKEN":this.o.csrf(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({text:a})});if(h.status!==200||o!==this.gen)return null;const y=await h.arrayBuffer();if(this.ctx)try{return{buffer:await this.ctx.decodeAudioData(y.slice(0))}}catch{}return{url:URL.createObjectURL(new Blob([y],{type:"audio/mpeg"}))}}catch{return null}finally{this.aborts.delete(c)}}async pump(){if(this.playing)return;const a=this.queue.shift();if(!a){this.ended&&this.idle();return}this.playing=!0,this.o.onSpeaking(!0);const o=this.gen,c=await a.sound;if(o!==this.gen)return;const h=a.display.split(" "),y=h.map(x=>x.length+2),g=y.reduce((x,P)=>x+P,0),l=x=>{let P=0,p=0;for(const d of y){if(P>x*g)break;P+=d,p++}p=Math.max(1,Math.min(h.length,p)),this.o.onCaption({words:h,shown:p}),this.o.onProgress((this.spoken+" "+h.slice(0,p).join(" ")).trim())},S=()=>{o===this.gen&&(cancelAnimationFrame(this.frame),this.spoken=(this.spoken+" "+a.display).trim(),this.o.onProgress(this.spoken),this.source=null,this.playing=!1,this.o.level.current=0,this.pump())},R=new Uint8Array(256),w=(x,P)=>{const p=()=>{if(o===this.gen){if(l(Math.min(1,x())),P&&this.analyser){this.analyser.getByteTimeDomainData(R);let d=0;for(const M of R){const k=(M-128)/128;d+=k*k}this.o.level.current=Math.min(1,Math.sqrt(d/R.length)*4)}else{const d=performance.now()/1e3;this.o.level.current=.35+.25*Math.abs(Math.sin(d*7.3))*Math.abs(Math.sin(d*2.1))}this.frame=requestAnimationFrame(p)}};p()};try{if(c&&"buffer"in c&&this.ctx&&this.analyser&&(this.ctx.state!=="running"&&await this.ctx.resume().catch(()=>{}),this.ctx.state==="running")){const p=this.ctx.createBufferSource();p.buffer=c.buffer,p.connect(this.analyser);const d=this.ctx.currentTime;p.onended=S,this.source=p,p.start(),w(()=>(this.ctx.currentTime-d)/Math.max(.2,c.buffer.duration),!0);return}if(c&&"url"in c){const p=this.element??(this.element=new Audio);p.src=c.url,p.onended=()=>{URL.revokeObjectURL(c.url),S()},p.onerror=S,await p.play(),w(()=>p.duration?p.currentTime/p.duration:0,!1);return}if(a.speech&&window.speechSynthesis){const p=new SpeechSynthesisUtterance(a.speech);p.rate=1.04;const d=window.speechSynthesis.getVoices().find(H=>/en[-_]US/i.test(H.lang)&&/Samantha|Google US|Aria|Jenny|Natural/i.test(H.name));d&&(p.voice=d);const M=performance.now();let k=0;p.onboundary=H=>{k=H.charIndex},p.onend=S,p.onerror=S,window.speechSynthesis.speak(p);const j=Math.max(.6,a.speech.length/15);w(()=>Math.max(k/a.speech.length,(performance.now()-M)/1e3/j),!1);return}const x=performance.now(),P=Math.max(.6,a.display.length/18);w(()=>(performance.now()-x)/1e3/P,!1),setTimeout(S,P*1e3)}catch{S()}}}const bt="ws-agent-open",Pt="ws-agent-convo",vt="ws-agent-nav",Lt=/^(ok(ay)?[, ]*)?(stop( listening)?|that'?s (all|it)|thanks?( you)?,? that'?s (all|it)|bye|goodbye|never ?mind|we'?re done)[.! ]*$/i,zt="ws-agent-thread",St="ws-agent-last",Ye=()=>{var t;return((t=document.querySelector('meta[name="csrf-token"]'))==null?void 0:t.content)??""},de=()=>Math.random().toString(36).slice(2,10),dt=typeof window<"u"?window.SpeechRecognition||window.webkitSpeechRecognition:void 0,kt="ws-jarvis-voice",Nt="ws-jarvis-hands-free";function jt(t){var a;try{const o=new URL(t,location.origin);if(o.origin!==location.origin||window.top!==window.self)return!1;let c=document.getElementById("ws-stage");const h=new URL(o.href);return h.searchParams.set("stage","1"),c?(a=c.contentWindow)==null||a.location.assign(h.href):(c=document.createElement("iframe"),c.id="ws-stage",c.title="CRM page",c.addEventListener("load",()=>{try{const y=c.contentWindow;if(y.location.href==="about:blank")return;const g=new URL(y.location.href);if(!g.pathname.startsWith("/admin")||g.pathname.startsWith("/admin/login")){g.searchParams.delete("stage"),location.href=g.href;return}g.searchParams.delete("stage"),history.replaceState({wsStage:g.href},"",g.href),document.title=y.document.title,y.document.querySelectorAll("a[href]").forEach(l=>{const S=l;(S.target==="_top"||S.target==="_parent")&&(S.target="")})}catch{}}),c.src=h.href,history.pushState({wsStage:o.href},"",o.href),document.body.appendChild(c),window.addEventListener("popstate",y=>{const g=y.state;g!=null&&g.wsStage?document.documentElement.classList.add("ws-stage-on"):document.documentElement.classList.remove("ws-stage-on")})),document.documentElement.classList.add("ws-stage-on"),!0}catch{return!1}}const _t=typeof navigator<"u"&&/Mac|iPhone|iPad/.test(navigator.platform),Ft=typeof navigator<"u"&&(/iPhone|iPad|iPod/.test(navigator.userAgent)||navigator.platform==="MacIntel"&&navigator.maxTouchPoints>1);var Yt;const Ot=typeof window<"u"&&typeof window.MediaRecorder<"u"&&!!((Yt=navigator.mediaDevices)!=null&&Yt.getUserMedia),_n="Microphone access is off for this site. To turn it on: tap aA in the address bar → Website Settings → Microphone → Allow. Or open Settings → Apps → Safari → Microphone and choose Allow. Then tap the mic again; no reload needed.",Fn="Microphone access is blocked for this site. Click the lock or site icon in the address bar, allow the microphone, then tap the mic again.",It="I couldn't find a microphone on this device.",On={off:"",asking:"Waiting for the microphone",listening:"Listening",transcribing:"Transcribing",blocked:"Microphone blocked"};async function Ut(t,a){const o=await fetch(t,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":Ye(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify(a)}),c=await o.json().catch(()=>({}));if(o.status===429)throw new Error("Give me a few seconds: too many requests in a row.");if(!o.ok&&!c.reply)throw new Error(c.message||"Something went wrong. Try again.");return c}function Dt(t){return t.slice(-14).map(a=>{if(a.from==="me")return{role:"user",content:a.text};const o=a.type==="action"?`[card: ${a.proposal.title}${a.proposal.lead?" · "+a.proposal.lead:""}${a.done?a.done.ok?" — confirmed and saved":" — cancelled":" — waiting for confirm"}]`:a.type==="draft"?`[email draft to ${a.draft.to_name||a.draft.lead}: ${a.draft.subject}]`:a.type==="brief"?a.sections.map(c=>c.title+": "+c.items.map(h=>h.title).join("; ")).join(`
`):"";return{role:"assistant",content:[a.text,o].filter(Boolean).join(`
`).slice(0,1500)}}).filter(a=>a.content.trim())}const In={idle:"Ready",listening:"Listening",voice:"Listening…",thinking:"Thinking",analyse:"Going through your CRM",review:"Writing",speaking:"Answering",error:"Something went wrong"};function Un({config:t}){const[a,o]=u.useState(()=>{try{return sessionStorage.getItem(bt)==="1"}catch{return!1}}),[c,h]=u.useState(()=>{try{return sessionStorage.getItem(Pt)==="1"}catch{return!1}}),y=u.useRef(c),g=u.useRef(null),[l,S]=u.useState(!1),[R,w]=u.useState(""),[x,P]=u.useState(!1),[p,d]=u.useState("idle"),[M,k]=u.useState(()=>{try{return JSON.parse(sessionStorage.getItem(zt)||"[]")}catch{return[]}}),j=u.useRef([]);j.current=M;const H=u.useRef(0),[Y,J]=u.useState(null),[F,Q]=u.useState(!1),[ae,I]=u.useState(null),$=u.useRef(null),[ie,m]=u.useState([]),b=u.useRef([]),A=u.useRef(new Set),V=u.useRef(0),L=u.useRef(0),Te=u.useRef(null),be=u.useRef(null),Oe=u.useCallback(e=>{const s=e.toLowerCase(),r=b.current.filter(f=>!A.current.has(f.kind+f.name)&&f.name.length>3&&s.includes(f.name.toLowerCase()));r.length&&(r.forEach(f=>A.current.add(f.kind+f.name)),m(f=>[...f,...r].slice(-4)))},[]),U=u.useRef(null);!U.current&&typeof window<"u"&&(U.current=new Nn({speakUrl:t.speakUrl,server:!!(t.speakUrl&&t.voice),csrf:Ye,level:H,onCaption:e=>{e&&J(e)},onProgress:e=>{$.current&&I({id:$.current,text:e}),Oe(e)},onSpeaking:e=>{if(Q(e),e){d("speaking");return}$.current=null,I(null),d(s=>s==="speaking"?"idle":s),be.current&&clearTimeout(be.current),be.current=setTimeout(()=>J(null),2500)}}));const Ke=u.useRef(new Map),Xe=u.useRef(null),ve=u.useRef(null),ye=u.useRef(null),nt=cn(),[pe,at]=u.useState(()=>{try{return localStorage.getItem(kt)!=="0"}catch{return!0}}),[Z,K]=u.useState("off"),xe=Z==="listening"||Z==="asking",oe=u.useRef(null),Se=u.useRef(null),$e=!!t.transcribeUrl&&Ot&&(Ft||!dt),le=$e||!!dt;u.useRef(null);const Re=u.useRef(!1),ce=u.useCallback(()=>{var e,s;(e=U.current)!=null&&e.busy&&(L.current=V.current),(s=U.current)==null||s.stop()},[]),Ie=u.useCallback(e=>{var s;e.trim()&&((s=U.current)==null||s.say(e))},[]),[ee,st]=u.useState(()=>{try{return localStorage.getItem(Nt)==="1"}catch{return!1}}),Ce=u.useRef(ee);u.useEffect(()=>{Ce.current=ee;try{localStorage.setItem(Nt,ee?"1":"0")}catch{}},[ee]);const ft=()=>{var e;if((e=U.current)==null||e.unlock(),ee){st(!1),h(!1),ce(),ne(!0);return}if(st(!0),!pe){at(!0);try{localStorage.setItem(kt,"1")}catch{}}le&&!xe&&!x&&me()};u.useEffect(()=>{if(!ee||!a)return;const e=s=>{var v,N;if(s.defaultPrevented||s.button!==0||s.metaKey||s.ctrlKey||s.shiftKey||s.altKey)return;const r=(N=(v=s.target)==null?void 0:v.closest)==null?void 0:N.call(v,"a[href]");if(!r||r.closest("#ws-agent")||r.target&&r.target!=="_self"||r.hasAttribute("download"))return;const f=new URL(r.href,location.href);f.origin!==location.origin||!f.pathname.startsWith("/admin")||f.pathname.includes("logout")||f.pathname===location.pathname&&f.hash||jt(f.href)&&s.preventDefault()};return document.addEventListener("click",e),()=>document.removeEventListener("click",e)},[ee,a]),u.useEffect(()=>{if(!ee||!a)return;const e=()=>{var s,r;(s=U.current)==null||s.unlock(),le&&!oe.current&&!Se.current&&!((r=U.current)!=null&&r.busy)&&me()};return document.addEventListener("pointerdown",e,{once:!0,capture:!0}),()=>document.removeEventListener("pointerdown",e,{capture:!0})},[]);const Ue=()=>{var e;(e=U.current)==null||e.unlock(),at(s=>{const r=!s;try{localStorage.setItem(kt,r?"1":"0")}catch{}return r||(ce(),d("idle")),r})},De=()=>{var e;(e=U.current)==null||e.unlock(),o(!0)};u.useEffect(()=>{try{sessionStorage.setItem(zt,JSON.stringify(M.slice(-30)))}catch{}},[M]),u.useEffect(()=>{try{sessionStorage.setItem(bt,a?"1":"0")}catch{}a||h(!1)},[a]),u.useEffect(()=>{y.current=c;try{sessionStorage.setItem(Pt,c?"1":"0")}catch{}},[c]),u.useEffect(()=>{var e;(e=Xe.current)==null||e.scrollTo({top:Xe.current.scrollHeight,behavior:nt?"auto":"smooth"})},[M,x,nt]),u.useEffect(()=>{const e=r=>{var f,v;(r.metaKey||r.ctrlKey)&&!r.shiftKey&&r.key.toLowerCase()==="j"?(r.preventDefault(),(f=U.current)==null||f.unlock(),o(N=>!N)):r.key==="Escape"&&a&&(h(!1),(v=U.current)!=null&&v.busy?ce():oe.current||Se.current?ne(!0):o(!1))};window.addEventListener("keydown",e);const s=()=>{var r;(r=U.current)==null||r.unlock(),o(!0)};return window.addEventListener("ws-agent-open",s),()=>{window.removeEventListener("keydown",e),window.removeEventListener("ws-agent-open",s)}},[a]),u.useEffect(()=>{if(a){S(!0);try{localStorage.setItem("ws-jarvis-met","1")}catch{}requestAnimationFrame(()=>{var e;return(e=ve.current)==null?void 0:e.focus()})}else ce(),ne(!0)},[a,ce]);const D=(e,s)=>{ye.current&&clearTimeout(ye.current),d(e),ye.current=setTimeout(()=>d("idle"),s)},ke=(e,s)=>{const r={id:de(),from:"agent",text:String(e.reply||"")},f=e.type==="brief"?{...r,type:"brief",sections:e.sections||[]}:e.type==="draft"?{...r,type:"draft",draft:e.draft}:e.type==="task"?{...r,type:"task",task:e.task}:e.type==="action"&&e.proposal?{...r,type:"action",proposal:e.proposal}:{...r,type:e.type==="error"?"error":"answer"};k(v=>[...v,f]),s&&e.type!=="error"&&f.text?Ie(f.text):D(e.type==="error"?"error":"speaking",e.type==="error"?2600:2e3)},Me=e=>{const s=(Array.isArray(e)?e:[]).find(r=>(r==null?void 0:r.type)==="navigate");if(s!=null&&s.url){try{const r=new URL(s.url,location.origin);if(r.origin!==location.origin)return;g.current=r.href}catch{return}k(r=>[...r,{id:de(),from:"agent",type:"answer",text:"Opening "+(s.label||"that page")+"…"}])}},He=(e,s)=>(Array.isArray(e)?e:[]).filter(r=>(r==null?void 0:r.type)!=="navigate").map(r=>r.type==="action"&&r.proposal?{id:de(),from:"agent",type:"action",text:"",proposal:r.proposal,group:s}:r.type==="draft"&&r.draft?{id:de(),from:"agent",type:"draft",text:"",draft:r.draft}:{id:de(),from:"agent",type:"brief",text:"",sections:r.sections||[]}),qe=(e,s)=>{const r=Et(s).replace(/\s+/g," ").trim();$.current=e,I({id:e,text:r});const f=r.split(" ").slice(-14);r&&J({words:f,shown:f.length}),Oe(r)},re=async(e,s="ask")=>{var O,i,E,_,T,q;const r=e.trim();if(s==="ask"&&!r)return;(O=Te.current)==null||O.abort(),Te.current=null;const f=++V.current;(i=U.current)==null||i.stop(),(E=U.current)==null||E.unlock();const v=pe||Re.current;Re.current=!1;const N=()=>v&&L.current!==f;b.current=[],A.current=new Set,m([]),J(null);try{sessionStorage.setItem(St,String(Date.now()))}catch{}k(C=>[...C,{id:de(),from:"me",text:s==="brief"?"Give me a few ideas":r}]),w(""),P(!0),ye.current&&clearTimeout(ye.current),d(s==="brief"||/attention|brief|focus|today|priorit|ideas/i.test(r)?"analyse":/email|draft|write/i.test(r)?"review":"thinking");try{if(!(s==="ask"&&!!t.streamUrl&&typeof ReadableStream<"u"&&typeof TextDecoder<"u")){const z=s==="brief"?await Ut(t.briefUrl,{}):await Ut(t.askUrl,{message:r,history:Dt(j.current),page:{path:location.pathname,title:document.title}});if(f!==V.current)return;if(z.type==="agent"){b.current=Array.isArray(z.records)?z.records:[];const he=de();k(Ee=>[...Ee,{id:he,from:"agent",type:"answer",text:String(z.reply||""),steps:z.steps||[]},...He(z.cards,he)]),Me(z.cards),v&&z.reply?($.current=he,Ie(String(z.reply))):(Oe(String(z.reply||"")),D("speaking",2e3))}else ke(z,v);return}const G=new AbortController;Te.current=G;const X=await fetch(t.streamUrl,{method:"POST",credentials:"same-origin",signal:G.signal,headers:{Accept:"text/event-stream","Content-Type":"application/json","X-CSRF-TOKEN":Ye(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({message:r,history:Dt(j.current),page:{path:location.pathname,title:document.title}})});if(X.status===429)throw new Error("Give me a few seconds: too many requests in a row.");if(!X.ok||!X.body){const z=await X.json().catch(()=>({}));throw new Error(z.message||"Something went wrong. Try again.")}const B=de();let fe="",W=!1,Le=!1,ze=[],ue=null;v&&((_=U.current)==null||_.begin());const Ne=X.body.getReader(),ge=new TextDecoder;let _e="";const ot=z=>{var he,Ee,it;if(z.t==="step"){if(ze=[...ze,String(z.text)],d("analyse"),N()&&!W&&!Le){Le=!0;const we=String(z.text);(he=U.current)==null||he.push((/deal/i.test(we)?"Let me pull up your deals.":/task/i.test(we)?"Checking your tasks.":/web/i.test(we)?"Let me look that up online.":/report/i.test(we)?"Let me run the numbers.":"Let me look that up.")+" ")}return}if(z.t==="records"){b.current=z.records||[];return}if(z.t==="reset"){fe="",N()&&((Ee=U.current)==null||Ee.begin()),W&&I({id:B,text:""});return}if(z.t==="done"){ue=z;return}z.t==="text"&&(W||(W=!0,$.current=B,I({id:B,text:""}),k(we=>[...we,{id:B,from:"agent",type:"answer",text:"",steps:ze}]),d("speaking")),fe+=String(z.text),N()?(it=U.current)==null||it.push(String(z.text)):qe(B,fe))};for(;;){const{value:z,done:he}=await Ne.read();if(f!==V.current){Ne.cancel().catch(()=>{});return}if(he)break;_e+=ge.decode(z,{stream:!0});let Ee;for(;(Ee=_e.indexOf(`

`))>=0;){const it=_e.slice(0,Ee);_e=_e.slice(Ee+2);const we=it.split(`
`).find(sn=>sn.startsWith("data:"));if(we)try{ot(JSON.parse(we.slice(5)))}catch{}}}const je=ue;if(!je)throw new Error("The answer was cut off. Try again.");if(je.type!=="agent"){W&&k(z=>z.filter(he=>he.id!==B)),$.current=null,I(null),ke(je,N());return}b.current=je.records||b.current;const gt=String(je.reply||"");k(z=>[...z.filter(he=>he.id!==B),{id:B,from:"agent",type:"answer",text:gt,steps:je.steps||ze},...He(je.cards,B)]),Me(je.cards),N()?W?(q=U.current)==null||q.finish():($.current=B,(T=U.current)==null||T.say(gt)):(Oe(gt),$.current=null,I(null),be.current&&clearTimeout(be.current),be.current=setTimeout(()=>J(null),4e3),D("speaking",1500))}catch(C){if(f!==V.current||(C==null?void 0:C.name)==="AbortError")return;$.current=null,I(null),k(G=>[...G,{id:de(),from:"agent",type:"error",text:C instanceof Error?C.message:"Something went wrong."}]),D("error",2600)}finally{f===V.current&&(P(!1),Te.current=null)}};u.useEffect(()=>{if(!a)return;let e=0;try{e=Number(sessionStorage.getItem(St)||0)}catch{}if(j.current.length&&Date.now()-e<2*3600*1e3)return;try{sessionStorage.setItem(St,String(Date.now()))}catch{}const s=t.userName.split(" ")[0]||"there",r=new Date().getHours(),v=`${r<5?`Hey ${s}, burning the midnight oil?`:r<12?`Good morning, ${s}! How's it going?`:r<18?`Hey ${s}, how's it going?`:`Good evening, ${s}! How's your day been?`} What can I help you with today, or want a few ideas?`,N=de();k(O=>[...O,{id:N,from:"agent",type:"answer",text:v}]),pe?($.current=N,Ie(v)):D("speaking",1600)},[a]);const te=(e,s="error")=>k(r=>[...r,{id:de(),from:"agent",type:s,text:e}]),ne=(e=!1)=>{var r;const s=Se.current;if(s){if(s.timers.forEach(f=>clearTimeout(f)),e&&(s.rec.ondataavailable=null),s.rec.state!=="inactive")try{s.rec.stop()}catch{}s.stream.getTracks().forEach(f=>f.stop()),(r=s.ctx)==null||r.close().catch(()=>{}),Se.current=null,e&&(K("off"),d("idle"))}if(oe.current){const f=oe.current;oe.current=null;try{e?f.abort():f.stop()}catch{}e&&(K("off"),d("idle"))}},Pe=()=>{h(!1),ne(!0),K("blocked"),te(Ft?_n:Fn),D("error",2600),setTimeout(()=>K(e=>e==="blocked"?"off":e),6e3)},Je=async e=>{if(!e.size){K("off"),d("idle");return}K("transcribing"),d("thinking");try{const s=new FormData,r=e.type.includes("webm")?"webm":e.type.includes("ogg")?"ogg":"m4a";s.append("audio",e,"jarvis."+r),s.append("language",(navigator.language||"en").slice(0,2));const f=await fetch(t.transcribeUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","X-CSRF-TOKEN":Ye(),"X-Requested-With":"XMLHttpRequest"},body:s}),v=await f.json().catch(()=>({}));if(K("off"),!f.ok){te(v.message||"I couldn't make out the recording. Try again, or type it."),D("error",2600);return}const N=String(v.text||"").trim();if(!N){if(y.current){h(!1),d("idle");return}te("I didn't catch anything. Tap the mic and try again, a little closer.","answer"),d("idle");return}if(Lt.test(N)){h(!1),d("idle");return}Re.current=!0,re(N)}catch{K("off"),te("I couldn't reach the server to transcribe that. Check the connection and try again."),D("error",2600)}},Ve=async()=>{K("asking"),d("voice");let e;try{e=await navigator.mediaDevices.getUserMedia({audio:{echoCancellation:!0,noiseSuppression:!0}})}catch(O){const i=O==null?void 0:O.name;i==="NotAllowedError"||i==="SecurityError"?Pe():(K("off"),te(i==="NotFoundError"?It:"The microphone didn't start. Close other apps using it and try again."),D("error",2600));return}const s=["audio/mp4","audio/webm;codecs=opus","audio/webm","audio/ogg"].find(O=>{var i;return(i=MediaRecorder.isTypeSupported)==null?void 0:i.call(MediaRecorder,O)});let r;try{r=s?new MediaRecorder(e,{mimeType:s}):new MediaRecorder(e)}catch{e.getTracks().forEach(O=>O.stop()),K("off"),te("This browser can't record audio. Type your message instead."),D("error",2600);return}const f=[];r.ondataavailable=O=>{var i;(i=O.data)!=null&&i.size&&f.push(O.data)},r.onstop=()=>{r.ondataavailable&&Je(new Blob(f,{type:r.mimeType||s||"audio/mp4"}))};const v=[window.setTimeout(()=>ne(),3e4)],N={rec:r,stream:e,timers:v};Se.current=N;try{const O=window.AudioContext||window.webkitAudioContext,i=new O;N.ctx=i;const E=i.createAnalyser();E.fftSize=1024,i.createMediaStreamSource(e).connect(E);const _=new Uint8Array(E.fftSize);let T=!1,q=0;const C=()=>{if(Se.current!==N)return;E.getByteTimeDomainData(_);let G=0;for(const B of _)G=Math.max(G,Math.abs(B-128));H.current=Math.min(1,G/50);const X=performance.now();if(G>18)T=!0,q=X;else if(T&&X-q>1600){H.current=0,ne();return}else if(!T&&y.current&&X-q>8e3){H.current=0,h(!1),ne(!0);return}v.push(window.setTimeout(C,120))};q=performance.now(),C()}catch{}r.start(),K("listening")},me=()=>{var f;if(Z==="transcribing"||Z==="asking")return;if(xe){ne();return}if((f=U.current)==null||f.unlock(),ce(),h(!0),$e){Ve();return}if(!dt)return;const e=new dt;e.lang=navigator.language||"en-US",e.interimResults=!0,e.continuous=!1;let s="",r=!1;e.onresult=v=>{s=Array.from(v.results).map(N=>{var O;return((O=N[0])==null?void 0:O.transcript)??""}).join(" ").trim(),w(s)},e.onerror=v=>{if(r=!0,oe.current=null,v.error==="not-allowed"||v.error==="service-not-allowed"){Pe();return}K("off"),d("idle"),v.error==="audio-capture"?te(It):v.error==="network"&&te("Speech recognition needs a connection. Try again, or type it.")},e.onend=()=>{if(oe.current=null,!r){if(K("off"),s&&Lt.test(s.trim())){h(!1),w(""),d("idle");return}s?(Re.current=!0,re(s)):(h(!1),d("idle"))}},oe.current=e,K("listening"),d("voice"),window.setTimeout(()=>{if(oe.current===e&&!s){r=!0;const v=y.current;if(h(!1),ne(!0),v)return;te(t.transcribeUrl&&Ot?"I didn't hear anything. Tap the mic and try again.":"Voice input isn't responding in this browser. Type your message instead.","answer")}},12e3);try{e.start()}catch{oe.current=null,K("off"),d("idle")}};u.useEffect(()=>{if(!a||x||F||Z!=="off")return;if(g.current){const s=g.current;g.current=null;const r=window.setTimeout(()=>{if(!jt(s)){try{sessionStorage.setItem(bt,"1"),sessionStorage.setItem(vt,"1")}catch{}location.href=s}},500);return()=>window.clearTimeout(r)}if(!(c||ee)||!le)return;const e=window.setTimeout(()=>{var s,r;(y.current||Ce.current)&&!((s=U.current)!=null&&s.busy)&&!((r=ve.current)!=null&&r.value.trim())&&me()},650);return()=>window.clearTimeout(e)},[a,x,F,Z,c,ee,M.length]),u.useEffect(()=>{let e=!1;try{e=sessionStorage.getItem(vt)==="1",sessionStorage.removeItem(vt)}catch{}e&&d("listening")},[]);const Qe=e=>{w(e),y.current&&(h(!1),ne(!0)),!x&&(ye.current&&clearTimeout(ye.current),d(e.trim()?"listening":"idle"))},rt=async(e,s)=>{var r;if(!t.actUrl)return"Changes aren't available here.";d("thinking");try{const f=await fetch(t.actUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":Ye(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({action:e.proposal.action,organization_id:e.proposal.organization_id,fields:s})}),v=await f.json().catch(()=>({}));return f.ok?(k(N=>N.map(O=>O.id===e.id?{...O,done:{ok:!0,message:v.message,url:v.url}}:O)),D("speaking",1800),pe&&Ie(v.message),null):(D("error",2400),(v.errors?(r=Object.values(v.errors)[0])==null?void 0:r[0]:null)||v.message||"That didn't save. Check the details and try again.")}catch{return D("error",2400),"I couldn't reach the CRM. Check the connection and try again."}},Be=async e=>{try{if(!(await fetch(t.tasksUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":Ye(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({title:e.task.title,due:e.task.due,organization_id:e.task.organization_id})})).ok)throw new Error;k(r=>r.map(f=>f.id===e.id?{...f,done:"added"}:f)),D("speaking",1200)}catch{k(s=>[...s,{id:de(),from:"agent",type:"error",text:"That task was not added. Try again from the Tasks board."}]),D("error",2600)}},pt=e=>{try{sessionStorage.setItem("ws-agent-draft",JSON.stringify({path:new URL(e.lead_url,location.origin).pathname,to:e.to,subject:e.subject,body:e.body}))}catch{}jt(e.lead_url+"#agent-draft")||location.assign(e.lead_url+"#agent-draft")},mt=[{label:"Give me ideas",act:()=>re("","brief")},{label:"Draft a follow-up email…",act:()=>{var e;w("Draft a follow-up email to "),(e=ve.current)==null||e.focus()}},{label:"Which deals went quiet?",act:()=>re("Which deals went quiet this week?")},...t.aiReady?[{label:"Revive my hottest quiet deals",act:()=>re("Find my 3 hottest deals that went quiet, draft a follow-up for each, and set a follow-up task for Friday.")}]:[],{label:"Log a call…",act:()=>{var e;w("Log a call with "),(e=ve.current)==null||e.focus()}},{label:"Remind me to…",act:()=>{var e;w("Remind me tomorrow to "),(e=ve.current)==null||e.focus()}}];return n.jsxs(n.Fragment,{children:[n.jsx(un,{children:!a&&n.jsxs(At.button,{type:"button",className:"ws-agent-fab",onClick:De,"aria-label":`Open Jarvis (${_t?"⌘":"Ctrl"}+J)`,title:`Jarvis · ${_t?"⌘":"Ctrl"}+J`,initial:{opacity:0,scale:.6},animate:{opacity:1,scale:1},exit:{opacity:0,scale:.6},transition:{type:"spring",stiffness:380,damping:26},children:[n.jsx("span",{className:"ws-agent-orb","aria-hidden":"true"}),n.jsx(dn,{size:18,strokeWidth:1.8,"aria-hidden":"true"})]},"agent-fab")}),l&&n.jsxs(At.section,{className:"ws-agent-panel",role:"dialog","aria-label":"Jarvis","aria-hidden":!a,initial:!1,animate:a?{opacity:1,y:0,scale:1,pointerEvents:"auto"}:{opacity:0,y:24,scale:.96,pointerEvents:"none"},transition:{type:"spring",stiffness:340,damping:30},style:{visibility:a?"visible":"hidden"},children:[n.jsxs("div",{className:"ws-agent-stage",children:[a&&n.jsxs(n.Fragment,{children:[n.jsx("div",{className:"ws-agent-mentions is-left","aria-hidden":!ie.length,children:ie.filter((e,s)=>s%2===0).map(e=>n.jsx(qt,{mention:e},e.kind+e.name))}),n.jsx("button",{type:"button",className:"ws-agent-figure","aria-label":F?"Stop talking":xe?"Stop listening":le?"Talk to Jarvis":"Jarvis",onClick:()=>{var e;if((e=U.current)!=null&&e.busy){ce(),le&&me();return}le&&!x&&me()},children:n.jsx(Pn,{state:Z==="blocked"?"error":p,levelRef:H,density:16e3,className:"absolute inset-0"})}),n.jsx("div",{className:"ws-agent-mentions is-right","aria-hidden":!ie.length,children:ie.filter((e,s)=>s%2===1).map(e=>n.jsx(qt,{mention:e},e.kind+e.name))}),n.jsx("p",{className:"ws-agent-caption","aria-hidden":"true",children:Y?Y.words.slice(Math.max(0,Y.shown-14),Y.shown).map((e,s,r)=>n.jsxs("span",{children:[e," "]},Y.shown-r.length+s)):null})]}),n.jsxs("header",{className:"ws-agent-head",children:[n.jsxs("div",{children:[n.jsx("b",{children:"Jarvis"}),n.jsxs("span",{"aria-live":"polite",children:[n.jsx("i",{className:"ws-agent-dot is-"+(Z==="blocked"?"error":p)}),On[Z]||(In[p]??"Working")]})]}),n.jsxs("div",{className:"ws-agent-headbtns",children:[le&&n.jsxs("button",{type:"button",className:"ws-agent-hf",onClick:ft,"aria-pressed":ee,title:ee?"Hands-free is on: I keep listening after every reply, even when we change pages. Tap to turn off.":"Turn on hands-free: talk without tapping, across pages.",children:[n.jsx("i",{}),"Hands-free"]}),c&&!ee&&n.jsx("button",{type:"button",className:"ws-agent-stop",onClick:()=>{h(!1),ce(),ne(!0)},"aria-label":"End the conversation",title:"Hands-free is on: I listen again after each reply. Tap to end.",children:"End"}),F&&n.jsxs("button",{type:"button",className:"ws-agent-stop",onClick:ce,"aria-label":"Stop talking",title:"Stop (Esc)",children:[n.jsx(Tt,{size:11,fill:"currentColor"}),"Stop"]}),n.jsx("button",{type:"button",onClick:Ue,"aria-pressed":pe,"aria-label":pe?"Stop reading replies aloud":"Read replies aloud",title:pe?"Voice on":"Voice off",children:pe?n.jsx(xn,{size:16}):n.jsx(wn,{size:16})}),n.jsx("button",{type:"button",onClick:()=>o(!1),"aria-label":"Close Jarvis",children:n.jsx(Gt,{size:16})})]})]})]}),n.jsxs("div",{className:"ws-agent-thread",ref:Xe,children:[!M.length&&n.jsxs("div",{className:"ws-agent-hello",children:[n.jsxs("p",{children:[n.jsxs("b",{children:["Hi ",t.userName.split(" ")[0],", I'm Jarvis."]})," ",t.aiReady?`Give me whole jobs: "find my 3 hottest quiet deals, draft follow-ups and set tasks for Friday." I look things up across your CRM, draft emails for you to review, and prepare changes you confirm. I know which page you're on, and I remember your preferences.`:`I can tell you what needs attention, answer questions like "which deals went quiet this week?", summarize a lead's history, draft emails for you to review, and set up changes that you confirm.`]}),!t.aiReady&&n.jsx("p",{className:"ws-agent-note",children:"Briefings, data questions and changes work now. Email drafts and smarter understanding need the AI model turned on in Settings → BlackSync AI."}),le&&n.jsx("p",{className:"ws-agent-note",children:`Tap me once and just talk: I answer, then listen again until you say "that's all", tap End, or go quiet. I stay open as you move around the CRM, and I can open pages for you.`}),n.jsx("p",{className:"ws-agent-note",children:"Nothing is saved until you press Confirm. I never send, delete or spend anything."})]}),M.map(e=>n.jsx("div",{className:"ws-agent-msg is-"+e.from+("type"in e?" is-"+e.type:""),children:e.from==="me"?n.jsx("p",{children:e.text}):n.jsx(Dn,{message:ae&&ae.id===e.id?{...e,text:ae.text}:e,liveText:(ae==null?void 0:ae.id)===e.id,onDraft:s=>re(`Draft a follow-up email to ${s}`),onOpenDraft:pt,onAddTask:Be,onSkipTask:s=>k(r=>r.map(f=>f.id===s?{...f,done:"skipped"}:f)),onConfirm:rt,onPrompt:s=>re(s),pending:M.filter(s=>s.from==="agent"&&s.type==="action"&&s.group===e.id&&!s.done).length,onConfirmAll:async()=>{var s;for(const r of j.current)r.from==="agent"&&r.type==="action"&&r.group===e.id&&!r.done&&await((s=Ke.current.get(r.id))==null?void 0:s())},register:(s,r)=>{r?Ke.current.set(s,r):Ke.current.delete(s)},onCancel:s=>k(r=>r.map(f=>f.id===s?{...f,done:{ok:!1,message:"Cancelled. Nothing was changed."}}:f))})},e.id)),x&&n.jsxs("div",{className:"ws-agent-msg is-agent is-typing","aria-label":"Working",children:[n.jsx("span",{}),n.jsx("span",{}),n.jsx("span",{})]})]}),n.jsxs("div",{className:"ws-agent-chips",children:[mt.map(e=>n.jsx("button",{type:"button",onClick:e.act,children:e.label},e.label)),!!M.length&&n.jsx("button",{type:"button",onClick:()=>{var e;(e=Te.current)==null||e.abort(),V.current++,ce(),P(!1),k([]),m([]),d("idle")},children:"Clear"})]}),n.jsxs("form",{className:"ws-agent-input",onSubmit:e=>{e.preventDefault(),re(R)},children:[n.jsx("textarea",{ref:ve,rows:1,value:R,maxLength:2e3,placeholder:Z==="listening"?ee?"Listening… just talk, I answer when you pause":"Listening… tap ■ when you're done":Z==="transcribing"?"Turning that into text…":"Ask Jarvis, or tell me what to draft…","aria-label":"Message Jarvis",onChange:e=>Qe(e.target.value),onBlur:()=>{!x&&p==="listening"&&d("idle")},onKeyDown:e=>{e.key==="Enter"&&!e.shiftKey&&(e.preventDefault(),re(R))}}),le&&n.jsx("button",{type:"button",className:"ws-agent-mic"+(xe?" is-on":"")+(Z==="transcribing"?" is-busy":"")+(Z==="blocked"?" is-blocked":""),onClick:me,disabled:Z==="transcribing","aria-pressed":xe,"aria-label":xe?"Stop listening":Z==="blocked"?"Microphone blocked: tap to try again":"Talk to Jarvis",children:xe?n.jsx(Tt,{size:14}):Z==="blocked"?n.jsx(mn,{size:16}):n.jsx(gn,{size:16})}),n.jsx("button",{type:"submit",disabled:!R.trim(),"aria-label":"Send to Jarvis",children:n.jsx(hn,{size:16})})]})]})]})}function qt({mention:t}){const a=t.kind==="deal"?"Deal":t.kind==="task"?"Task":t.kind==="contact"?"Contact":"Lead";return n.jsxs("a",{className:"ws-agent-mention",href:t.url,children:[n.jsx("i",{children:a}),n.jsx("b",{children:t.name}),(t.detail||(t.label!==t.name?t.label.split(" · ").slice(1).join(" · "):""))&&n.jsx("small",{children:t.detail||t.label.split(" · ").slice(1).join(" · ")})]})}function Dn({message:t,liveText:a=!1,onDraft:o,onOpenDraft:c,onAddTask:h,onSkipTask:y,onConfirm:g,onCancel:l,onPrompt:S,pending:R=0,onConfirmAll:w,register:x}){const[P,p]=u.useState(t.type==="draft"?t.draft.subject:""),[d,M]=u.useState(t.type==="draft"?t.draft.body:""),[k,j]=u.useState(!1),[H,Y]=u.useState(()=>t.type==="action"?Object.fromEntries(t.proposal.fields.map(m=>[m.name,String(m.value??"")])):{}),[J,F]=u.useState(!1),[Q,ae]=u.useState(null),I=u.useRef(H);I.current=H;const $=u.useRef(!1),ie=u.useCallback(async()=>{t.type!=="action"||t.done||$.current||t.proposal.fields.some(m=>m.required&&!String(I.current[m.name]??"").trim())||($.current=!0,F(!0),ae(null),ae(await g(t,I.current)),$.current=!1,F(!1))},[t,g]);if(u.useEffect(()=>{if(!(t.type!=="action"||t.done||!x))return x(t.id,ie),()=>x(t.id,null)},[t,x,ie]),t.type==="action"){const m=t.proposal,b=m.fields.filter(A=>A.required&&!String(H[A.name]??"").trim()).map(A=>A.label);return t.done?n.jsxs("div",{className:"ws-agent-task",children:[t.text&&n.jsx("p",{children:t.text}),n.jsxs("div",{className:"ws-agent-taskcard"+(t.done.ok?" is-done":" is-cancelled"),children:[t.done.ok?n.jsx(yt,{size:15}):n.jsx(Gt,{size:15}),n.jsxs("div",{children:[n.jsxs("b",{children:[m.title,m.lead?" · "+m.lead:""]}),n.jsx("small",{children:t.done.message})]})]}),t.done.ok&&t.done.url&&n.jsx("div",{className:"ws-agent-actions",children:n.jsxs("a",{className:"is-link",href:t.done.url,children:["Open",n.jsx(lt,{size:14})]})})]}):n.jsxs("form",{className:"ws-agent-act","data-group":t.group,onSubmit:A=>{A.preventDefault(),ie()},children:[t.text&&n.jsx("p",{children:t.text}),n.jsxs("div",{className:"ws-agent-mail",children:[n.jsxs("div",{children:[n.jsx("span",{children:"Change"}),n.jsx("b",{children:m.title}),m.lead&&(m.lead_url?n.jsx("a",{href:m.lead_url,children:m.lead}):n.jsx("em",{children:m.lead}))]}),m.fields.map(A=>n.jsxs("label",{className:A.type==="textarea"?"is-wide":"",children:[n.jsxs("span",{children:[A.label,A.required?" *":""]}),A.type==="select"?n.jsx("select",{value:H[A.name]??"",onChange:V=>Y(L=>({...L,[A.name]:V.target.value})),children:(A.options??[]).map(V=>n.jsx("option",{value:String(V.value),children:V.label},String(V.value)))}):A.type==="textarea"?n.jsx("textarea",{rows:3,value:H[A.name]??"",maxLength:5e3,onChange:V=>Y(L=>({...L,[A.name]:V.target.value}))}):n.jsx("input",{type:A.type,inputMode:A.type==="number"?"decimal":void 0,min:A.type==="number"?0:void 0,step:A.type==="number"?"any":void 0,value:H[A.name]??"",maxLength:255,onChange:V=>Y(L=>({...L,[A.name]:V.target.value}))})]},A.name))]}),Q&&n.jsx("p",{className:"ws-agent-problem",role:"alert",children:Q}),n.jsxs("div",{className:"ws-agent-actions",children:[n.jsx("button",{type:"submit",className:"is-primary",disabled:J||!!b.length,title:b.length?"Fill in: "+b.join(", "):void 0,children:J?"Saving…":"Confirm"}),n.jsx("button",{type:"button",onClick:()=>l(t.id),disabled:J,children:"Cancel"})]})]})}if(t.type==="brief")return n.jsxs("div",{className:"ws-agent-brief",children:[t.text&&n.jsx("p",{children:t.text}),t.sections.map(m=>n.jsxs("section",{children:[n.jsxs("h4",{children:[m.title," ",n.jsx("small",{children:m.items.length})]}),n.jsx("ul",{children:m.items.map((b,A)=>n.jsxs("li",{className:b.url?"":"is-plain",children:[b.url&&(!b.external||/^https?:\/\//i.test(b.url))?n.jsxs("a",{href:b.url,...b.external?{target:"_blank",rel:"noopener noreferrer nofollow"}:{},children:[n.jsx("b",{children:b.title}),n.jsx("small",{children:b.detail})]}):n.jsxs("div",{children:[n.jsx("b",{children:b.title}),n.jsx("small",{children:b.detail})]}),b.prompt?n.jsx("button",{type:"button",className:"ws-agent-do",onClick:()=>S(b.prompt),children:b.prompt_label||"Handle it"}):b.lead_id&&n.jsx("button",{type:"button",onClick:()=>o(b.title),title:"Draft a follow-up email",children:n.jsx(fn,{size:13})}),b.url&&n.jsx(lt,{size:13,"aria-hidden":"true"})]},A))}),m.actions&&m.actions.length>0&&n.jsx("div",{className:"ws-agent-oneTap",children:m.actions.map(b=>n.jsx("button",{type:"button",onClick:()=>S(b.prompt),children:b.label},b.label))})]},m.key))]});if(t.type==="draft"){const m=t.draft;return n.jsxs("div",{className:"ws-agent-draft",children:[t.text&&n.jsx("p",{children:t.text}),m.review_url&&n.jsx("p",{className:"ws-agent-note",children:"Saved to Jarvis drafts in your inbox. Nothing sends until you approve it."}),n.jsxs("div",{className:"ws-agent-mail",children:[n.jsxs("div",{children:[n.jsx("span",{children:"To"}),m.to?n.jsx("b",{children:m.to_name?`${m.to_name} <${m.to}>`:m.to}):n.jsxs("em",{children:["No email on file for ",m.lead]})]}),n.jsxs("label",{children:[n.jsx("span",{children:"Subject"}),n.jsx("input",{value:P,onChange:b=>p(b.target.value),maxLength:255})]}),n.jsx("textarea",{value:d,onChange:b=>M(b.target.value),rows:8,"aria-label":"Email body"})]}),n.jsxs("div",{className:"ws-agent-actions",children:[m.review_url&&P===m.subject&&d===m.body?n.jsxs("a",{className:"is-primary",href:m.review_url,children:["Review & send",n.jsx(lt,{size:14})]}):n.jsxs("button",{type:"button",className:"is-primary",onClick:()=>c({...m,subject:P,body:d}),children:["Review & send from lead",n.jsx(lt,{size:14})]}),n.jsxs("button",{type:"button",onClick:()=>{var b;(b=navigator.clipboard)==null||b.writeText(`Subject: ${P}

${d}`),j(!0),setTimeout(()=>j(!1),1600)},children:[k?n.jsx(yt,{size:14}):n.jsx(pn,{size:14}),k?"Copied":"Copy"]})]})]})}if(t.type==="task"){const m=t.task;return n.jsxs("div",{className:"ws-agent-task",children:[t.text&&n.jsx("p",{children:t.text}),n.jsxs("div",{className:"ws-agent-taskcard",children:[n.jsx(yn,{size:15}),n.jsxs("div",{children:[n.jsx("b",{children:m.title}),n.jsx("small",{children:[m.due?"Due "+new Date(m.due+"T12:00:00").toLocaleDateString(void 0,{weekday:"short",month:"short",day:"numeric"}):"No due date",m.lead].filter(Boolean).join(" · ")})]})]}),t.done?n.jsx("p",{className:"ws-agent-note",children:t.done==="added"?"Added to your tasks.":"Skipped."}):n.jsxs("div",{className:"ws-agent-actions",children:[n.jsx("button",{type:"button",className:"is-primary",onClick:()=>h(t),children:"Add task"}),n.jsx("button",{type:"button",onClick:()=>y(t.id),children:"Not now"})]})]})}return n.jsxs("div",{className:"ws-agent-answer",children:[t.type==="answer"&&t.steps&&t.steps.length>0&&n.jsxs("details",{className:"ws-agent-steps",children:[n.jsx("summary",{children:t.steps.length===1?t.steps[0]:`Did ${t.steps.length} things`}),n.jsx("ul",{children:t.steps.map((m,b)=>n.jsx("li",{children:m},b))})]}),a&&!t.text?n.jsxs("p",{className:"ws-agent-dots","aria-label":"Jarvis is talking",children:[n.jsx("span",{}),n.jsx("span",{}),n.jsx("span",{})]}):n.jsx("p",{className:a?"is-live":void 0,children:t.text}),R>1&&w&&n.jsxs("div",{className:"ws-agent-actions",children:[n.jsxs("button",{type:"button",className:"is-primary",onClick:w,children:[n.jsx(yt,{size:14}),"Confirm all ",R]}),n.jsx("small",{className:"ws-agent-note",children:"Or check and confirm each card below."})]})]})}const Bt=document.getElementById("ws-agent"),Wt=document.getElementById("ws-agent-config");Bt&&Wt&&ln.createRoot(Bt).render(n.jsx(Un,{config:JSON.parse(Wt.textContent||"{}")}));
